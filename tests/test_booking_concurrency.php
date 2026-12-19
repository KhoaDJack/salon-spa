<?php
/**
 * Kiểm thử tự động Đợt 3:
 *  - Phần A (#11): 10 ca giao thoa khoảng thời gian (bao gồm G6, G7, biên sát giờ, đơn hủy, tự điều chỉnh)
 *  - Phần B (#8):  Kiểm thử tranh chấp đồng thời đa tiến trình thật (Race Condition Test)
 *                  với khóa dòng SELECT ... FOR UPDATE trên MariaDB 13.0.2
 *
 * Cách chạy: php tests/test_booking_concurrency.php
 * An toàn: Toàn bộ dữ liệu test nằm ở các ngày tương lai 2027-06-15..18 và được dọn sạch trong khối finally.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/booking_conflict.php';

// -----------------------------------------------------------------------------
// CHẾ ĐỘ WORKER CON (được gọi song song từ tiến trình cha qua proc_open)
// -----------------------------------------------------------------------------
if (($argv[1] ?? '') === '--worker') {
    $barrierTs = (float)($argv[2] ?? 0);
    $staffId   = (int)($argv[3] ?? 0);
    $appDate   = (string)($argv[4] ?? '2027-06-16');
    $appTime   = (string)($argv[5] ?? '14:00:00');
    $durMins   = (int)($argv[6] ?? 60);
    $serviceId = (int)($argv[7] ?? 1);
    $workerTag = (string)($argv[8] ?? 'W');

    // Chờ đúng mốc đồng bộ để mọi tiến trình cùng đập vào DB tại một thời điểm
    while (microtime(true) < $barrierTs) {
        usleep(500);
    }

    $t0 = microtime(true);
    try {
        $pdo->beginTransaction();
        $res = lock_and_validate_booking_slot($pdo, $staffId, $appDate, $appTime, $durMins);
        if (!$res['ok']) {
            $pdo->rollBack();
            echo json_encode([
                'worker'   => $workerTag,
                'status'   => 'blocked',
                'staff_id' => 0,
                'ms'       => round((microtime(true) - $t0) * 1000, 2),
                'msg'      => $res['message'],
            ], JSON_UNESCAPED_UNICODE);
            exit(0);
        }

        // Giả lập độ trễ xử lý nhẹ (25ms) bên trong transaction để ép chồng chéo thật giữa các tiến trình
        usleep(25000);

        $assignedStaff = (int)$res['staff_id'];
        $ins = $pdo->prepare("
            INSERT INTO appointments
                (customer_name, customer_phone, service_id, total_price, total_duration, staff_id, appointment_date, appointment_time, status, note, is_walkin)
            VALUES
                (:name, '0900000001', :srv, 100000, :dur, :sid, :dt, :tm, 'pending', 'CONCURRENCY_TEST', 0)
        ");
        $ins->execute([
            ':name' => 'Test ' . $workerTag,
            ':srv'  => $serviceId,
            ':dur'  => $durMins,
            ':sid'  => $assignedStaff,
            ':dt'   => $appDate,
            ':tm'   => normalize_booking_time($appTime),
        ]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->commit();

        echo json_encode([
            'worker'   => $workerTag,
            'status'   => 'inserted',
            'app_id'   => $newId,
            'staff_id' => $assignedStaff,
            'ms'       => round((microtime(true) - $t0) * 1000, 2),
        ], JSON_UNESCAPED_UNICODE);
        exit(0);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode([
            'worker' => $workerTag,
            'status' => 'error',
            'ms'     => round((microtime(true) - $t0) * 1000, 2),
            'msg'    => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
        exit(0);
    }
}

// -----------------------------------------------------------------------------
// TIẾN TRÌNH CHA: CHẠY TOÀN BỘ BỘ KIỂM THỬ
// -----------------------------------------------------------------------------
$testDates = ['2027-06-15', '2027-06-16', '2027-06-17', '2027-06-18'];
$cleanup = function () use ($pdo, $testDates) {
    $ph = implode(',', array_fill(0, count($testDates), '?'));
    $del = $pdo->prepare("DELETE FROM appointments WHERE appointment_date IN ($ph) AND note = 'CONCURRENCY_TEST'");
    $del->execute($testDates);
};

$runParallelWorkers = function (array $specs) {
    $barrier = microtime(true) + 0.35;
    $phpBin  = PHP_BINARY;
    $script  = __FILE__;
    $procs   = [];
    $pipesList = [];

    foreach ($specs as $idx => $sp) {
        $cmd = [
            $phpBin,
            $script,
            '--worker',
            sprintf('%.6f', $barrier),
            (string)$sp['staff_id'],
            (string)$sp['date'],
            (string)$sp['time'],
            (string)$sp['dur'],
            (string)$sp['service_id'],
            (string)$sp['tag'],
        ];
        $desc = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $p = proc_open($cmd, $desc, $pipes);
        if (!is_resource($p)) {
            throw new RuntimeException("Cannot spawn worker {$sp['tag']}");
        }
        fclose($pipes[0]);
        $procs[$idx]     = $p;
        $pipesList[$idx] = $pipes;
    }

    $results = [];
    foreach ($procs as $idx => $p) {
        $stdout = stream_get_contents($pipesList[$idx][1]);
        $stderr = stream_get_contents($pipesList[$idx][2]);
        fclose($pipesList[$idx][1]);
        fclose($pipesList[$idx][2]);
        proc_close($p);

        $decoded = json_decode(trim($stdout), true);
        if (!is_array($decoded)) {
            $decoded = ['worker' => $specs[$idx]['tag'], 'status' => 'error', 'msg' => "RAW: $stdout | ERR: $stderr"];
        }
        $results[] = $decoded;
    }
    return $results;
};

$allPassed = true;

try {
    $cleanup();

    $activeStaffIds = $pdo->query("SELECT id FROM staff WHERE status = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
    $firstStaffId   = (int)($activeStaffIds[0] ?? 0);
    $firstServiceId = (int)$pdo->query("SELECT id FROM services WHERE status = 1 ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($firstStaffId <= 0 || $firstServiceId <= 0) {
        throw new RuntimeException('Cần tối thiểu 1 nhân viên và 1 dịch vụ đang hoạt động trong CSDL.');
    }

    echo "=================================================================\n";
    echo "PHAN A (#11): KIEM THU GIAO THOA KHOANG THOI GIAN (10 CA)\n";
    echo "=================================================================\n";

    // Gieo 1 đơn active 09:00-10:00 (60p) và 1 đơn cancelled 11:00-12:00 (60p) ngày 2027-06-15
    $seed = $pdo->prepare("
        INSERT INTO appointments
            (customer_name, customer_phone, service_id, total_price, total_duration, staff_id, appointment_date, appointment_time, status, note, is_walkin)
        VALUES
            ('Seed Active', '0900000001', :srv, 250000, 60, :sid, '2027-06-15', '09:00:00', 'confirmed', 'CONCURRENCY_TEST', 0)
    ");
    $seed->execute([':srv' => $firstServiceId, ':sid' => $firstStaffId]);
    $seedActiveId = (int)$pdo->lastInsertId();

    $seedCancel = $pdo->prepare("
        INSERT INTO appointments
            (customer_name, customer_phone, service_id, total_price, total_duration, staff_id, appointment_date, appointment_time, status, note, is_walkin)
        VALUES
            ('Seed Cancelled', '0900000001', :srv, 250000, 60, :sid, '2027-06-15', '11:00:00', 'cancelled', 'CONCURRENCY_TEST', 0)
    ");
    $seedCancel->execute([':srv' => $firstServiceId, ':sid' => $firstStaffId]);

    $overlapCases = [
        ['id' => 'C01', 'desc' => 'Trung dung moc bat dau 09:00 (30p)',           'time' => '09:00', 'dur' => 30,  'excl' => 0,             'expect_ok' => false],
        ['id' => 'C02', 'desc' => '[G6] Bat dau giua don cu 09:30 (30p)',         'time' => '09:30', 'dur' => 30,  'excl' => 0,             'expect_ok' => false],
        ['id' => 'C03', 'desc' => '[G6] Bat dau giua & keo qua 10:00: 09:30(60p)','time' => '09:30', 'dur' => 60,  'excl' => 0,             'expect_ok' => false],
        ['id' => 'C04', 'desc' => '[G7] Bat dau truoc & chom vao 08:30 (60p)',    'time' => '08:30', 'dur' => 60,  'excl' => 0,             'expect_ok' => false],
        ['id' => 'C05', 'desc' => '[G7] Bao trum toan bo don cu 08:30 (120p)',    'time' => '08:30', 'dur' => 120, 'excl' => 0,             'expect_ok' => false],
        ['id' => 'C06', 'desc' => 'Nam gon ben trong don cu 09:15 (30p)',         'time' => '09:15', 'dur' => 30,  'excl' => 0,             'expect_ok' => false],
        ['id' => 'C07', 'desc' => 'Noi tiep sat bien sau 10:00 (30p)',            'time' => '10:00', 'dur' => 30,  'excl' => 0,             'expect_ok' => true],
        ['id' => 'C08', 'desc' => 'Noi tiep sat bien truoc 08:30 (30p)',          'time' => '08:30', 'dur' => 30,  'excl' => 0,             'expect_ok' => true],
        ['id' => 'C09', 'desc' => 'Trung don da cancelled 11:00 (60p)',           'time' => '11:00', 'dur' => 60,  'excl' => 0,             'expect_ok' => true],
        ['id' => 'C10', 'desc' => 'Admin doi gio chinh don do 09:15 (excl=self)', 'time' => '09:15', 'dur' => 60,  'excl' => $seedActiveId, 'expect_ok' => true],
    ];

    $partAPass = 0;
    foreach ($overlapCases as $tc) {
        $pdo->beginTransaction();
        $res = lock_and_validate_booking_slot($pdo, $firstStaffId, '2027-06-15', $tc['time'], $tc['dur'], $tc['excl']);
        $pdo->rollBack();

        $ok = ($res['ok'] === $tc['expect_ok']);
        if ($ok) {
            $partAPass++;
        } else {
            $allPassed = false;
        }
        $tag = $ok ? 'PASS' : 'FAIL';
        echo sprintf("  [%s] %s - %-42s (expect=%s, actual=%s)\n",
            $tag, $tc['id'], $tc['desc'],
            $tc['expect_ok'] ? 'ALLOW' : 'BLOCK',
            $res['ok'] ? 'ALLOW' : 'BLOCK'
        );
    }
    echo "=> Ket qua Phan A: $partAPass/" . count($overlapCases) . " dat.\n\n";

    echo "=================================================================\n";
    echo "PHAN B (#8): KIEM THU TRANH CHAP DONG THOI DA TIEN TRINH (RACE)\n";
    echo "=================================================================\n";

    // Kịch bản R1: 5 tiến trình song song đặt ĐÚNG 1 thợ, ĐÚNG 14:00 (60p)
    $specsR1 = [];
    for ($i = 1; $i <= 5; $i++) {
        $specsR1[] = ['staff_id' => $firstStaffId, 'date' => '2027-06-16', 'time' => '14:00:00', 'dur' => 60, 'service_id' => $firstServiceId, 'tag' => "R1-$i"];
    }
    $resR1 = $runParallelWorkers($specsR1);
    $r1Ins = count(array_filter($resR1, fn($x) => $x['status'] === 'inserted'));
    $r1Blk = count(array_filter($resR1, fn($x) => $x['status'] === 'blocked'));
    $r1Err = count(array_filter($resR1, fn($x) => $x['status'] === 'error'));
    $r1Db  = (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date='2027-06-16' AND staff_id=$firstStaffId AND note='CONCURRENCY_TEST'")->fetchColumn();
    $r1Ok  = ($r1Ins === 1 && $r1Blk === 4 && $r1Err === 0 && $r1Db === 1);
    if (!$r1Ok) $allPassed = false;
    echo sprintf("  [%s] R1 (5 request song song cung tho #%d, cung 14:00-15:00): inserted=%d, blocked=%d, error=%d, db_rows=%d\n",
        $r1Ok ? 'PASS' : 'FAIL', $firstStaffId, $r1Ins, $r1Blk, $r1Err, $r1Db
    );

    // Kịch bản R2: 5 tiến trình song song đặt CÙNG 1 thợ với các khung giờ giao thoa nhau (14:00 60p, 14:15 45p, 14:30 60p, 13:30 60p, 14:45 30p)
    $r2Times = [
        ['14:00:00', 60],
        ['14:15:00', 45],
        ['14:30:00', 60],
        ['13:30:00', 60],
        ['14:45:00', 30],
    ];
    $specsR2 = [];
    foreach ($r2Times as $i => $t) {
        $specsR2[] = ['staff_id' => $firstStaffId, 'date' => '2027-06-17', 'time' => $t[0], 'dur' => $t[1], 'service_id' => $firstServiceId, 'tag' => 'R2-' . ($i + 1)];
    }
    $resR2 = $runParallelWorkers($specsR2);
    $r2Ins = count(array_filter($resR2, fn($x) => $x['status'] === 'inserted'));
    $r2Blk = count(array_filter($resR2, fn($x) => $x['status'] === 'blocked'));
    $r2Err = count(array_filter($resR2, fn($x) => $x['status'] === 'error'));
    // Kiểm tra toán học trong DB: KHÔNG có bất kỳ cặp đơn nào bị giao thoa nhau!
    $r2OverlapPairs = (int)$pdo->query("
        SELECT COUNT(*) FROM appointments a
        JOIN appointments b
          ON a.staff_id = b.staff_id
         AND a.appointment_date = b.appointment_date
         AND a.id < b.id
         AND a.appointment_time < ADDTIME(b.appointment_time, SEC_TO_TIME(b.total_duration * 60))
         AND ADDTIME(a.appointment_time, SEC_TO_TIME(a.total_duration * 60)) > b.appointment_time
        WHERE a.appointment_date = '2027-06-17' AND a.note = 'CONCURRENCY_TEST' AND b.note = 'CONCURRENCY_TEST'
    ")->fetchColumn();
    $r2Ok = ($r2Ins >= 1 && $r2Err === 0 && $r2OverlapPairs === 0);
    if (!$r2Ok) $allPassed = false;
    echo sprintf("  [%s] R2 (5 request song song giao thoa khung gio tho #%d): inserted=%d, blocked=%d, error=%d, overlap_pairs_in_db=%d\n",
        $r2Ok ? 'PASS' : 'FAIL', $firstStaffId, $r2Ins, $r2Blk, $r2Err, $r2OverlapPairs
    );

    // Kịch bản R3: (số thợ hoạt động + 3) tiến trình song song chọn Tự động gán thợ (staff_id=0) cùng lúc 15:00-16:00
    $staffCnt = count($activeStaffIds);
    $totalR3  = $staffCnt + 3;
    $specsR3  = [];
    for ($i = 1; $i <= $totalR3; $i++) {
        $specsR3[] = ['staff_id' => 0, 'date' => '2027-06-18', 'time' => '15:00:00', 'dur' => 60, 'service_id' => $firstServiceId, 'tag' => "R3-$i"];
    }
    $resR3 = $runParallelWorkers($specsR3);
    $r3Ins = count(array_filter($resR3, fn($x) => $x['status'] === 'inserted'));
    $r3Blk = count(array_filter($resR3, fn($x) => $x['status'] === 'blocked'));
    $r3Err = count(array_filter($resR3, fn($x) => $x['status'] === 'error'));
    $r3DistinctStaff = (int)$pdo->query("SELECT COUNT(DISTINCT staff_id) FROM appointments WHERE appointment_date='2027-06-18' AND note='CONCURRENCY_TEST'")->fetchColumn();
    $r3TotalRows     = (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date='2027-06-18' AND note='CONCURRENCY_TEST'")->fetchColumn();
    $r3Ok = ($r3Ins === $staffCnt && $r3Blk === 3 && $r3Err === 0 && $r3DistinctStaff === $staffCnt && $r3TotalRows === $staffCnt);
    if (!$r3Ok) $allPassed = false;
    echo sprintf("  [%s] R3 (%d request song song auto-assign / %d tho): inserted=%d, blocked=%d, error=%d, distinct_staff=%d/%d\n",
        $r3Ok ? 'PASS' : 'FAIL', $totalR3, $staffCnt, $r3Ins, $r3Blk, $r3Err, $r3DistinctStaff, $r3TotalRows
    );

    echo "\n=================================================================\n";
    echo $allPassed ? "TONG KET: TAT CA KIEM THU DOT 3 DEU DAT (100% PASS)!\n" : "TONG KET: CO CA THAT BAI - CAN KIEM TRA LAI!\n";
    echo "=================================================================\n";
} finally {
    $cleanup();
}

exit($allPassed ? 0 : 1);
