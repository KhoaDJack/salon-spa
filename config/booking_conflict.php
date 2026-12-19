<?php
/**
 * Bộ xử lý chống trùng lịch theo giao thoa khoảng thời gian (#11)
 * kết hợp khóa bi quan cấp dòng SELECT ... FOR UPDATE chống race condition (#8).
 *
 * Quy ước khoảng thời gian nửa mở [start, end):
 *   Hai lịch hẹn [old_start, old_end) và [new_start, new_end) bị giao thoa khi và chỉ khi:
 *   old_start < new_end  AND  old_end > new_start
 *   (Cho phép đặt nối tiếp sát giờ: đơn cũ kết thúc 10:00, đơn mới bắt đầu 10:00 -> HỢP LỆ)
 */

if (!function_exists('normalize_booking_time')) {
    function normalize_booking_time(string $timeStr): string {
        $ts = strtotime($timeStr);
        if ($ts === false) {
            return '00:00:00';
        }
        return date('H:i:s', $ts);
    }
}

if (!function_exists('format_end_time_hm')) {
    function format_end_time_hm(string $startTimeHms, int $durationMins): string {
        $parts = explode(':', $startTimeHms);
        $totalMins = ((int)($parts[0] ?? 0) * 60) + (int)($parts[1] ?? 0) + max(1, $durationMins);
        $h = intdiv($totalMins, 60);
        $m = $totalMins % 60;
        return sprintf('%02d:%02d', $h, $m);
    }
}

/**
 * Tìm 1 lịch hẹn xung đột (giao thoa khoảng thời gian) của một thợ cụ thể.
 * PHẢI được gọi bên trong $pdo->beginTransaction() sau khi đã khóa dòng staff tương ứng.
 * Sử dụng SELECT ... FOR UPDATE (current read) để luôn thấy dữ liệu mới nhất vừa commit.
 */
if (!function_exists('find_staff_time_conflict')) {
    function find_staff_time_conflict(
        PDO $pdo,
        int $staffId,
        string $appointmentDate,
        string $appointmentTime,
        int $durationMins,
        int $excludeAppointmentId = 0
    ): ?array {
        $startHms = normalize_booking_time($appointmentTime);
        $dur = max(1, $durationMins);

        $sql = "
            SELECT
                id,
                appointment_time,
                COALESCE(NULLIF(total_duration, 0), 30) AS effective_duration,
                ADDTIME(appointment_time, SEC_TO_TIME(COALESCE(NULLIF(total_duration, 0), 30) * 60)) AS end_time
            FROM appointments
            WHERE staff_id = :staff_id
              AND appointment_date = :app_date
              AND status NOT IN ('cancelled')
              AND (:exclude_id = 0 OR id <> :exclude_id_cmp)
              AND appointment_time < ADDTIME(:new_start_1, SEC_TO_TIME(:new_dur * 60))
              AND ADDTIME(appointment_time, SEC_TO_TIME(COALESCE(NULLIF(total_duration, 0), 30) * 60)) > :new_start_2
            ORDER BY appointment_time ASC
            LIMIT 1
            FOR UPDATE
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':staff_id'       => $staffId,
            ':app_date'       => $appointmentDate,
            ':exclude_id'     => $excludeAppointmentId,
            ':exclude_id_cmp' => $excludeAppointmentId,
            ':new_start_1'    => $startHms,
            ':new_dur'        => $dur,
            ':new_start_2'    => $startHms,
        ]);

        $conflict = $stmt->fetch(PDO::FETCH_ASSOC);
        return $conflict ?: null;
    }
}

/**
 * Khóa hàng thợ (SELECT ... FOR UPDATE) và xác nhận/gán thợ không bị trùng khoảng thời gian.
 * PHẢI gọi bên trong $pdo->beginTransaction().
 *
 * Trả về:
 *   ['ok' => true,  'staff_id' => int, 'conflict' => null,  'message' => '']
 *   ['ok' => false, 'staff_id' => 0,   'conflict' => ?array, 'message' => string]
 */
if (!function_exists('lock_and_validate_booking_slot')) {
    function lock_and_validate_booking_slot(
        PDO $pdo,
        int $requestedStaffId,
        string $appointmentDate,
        string $appointmentTime,
        int $durationMins,
        int $excludeAppointmentId = 0
    ): array {
        $startHms   = normalize_booking_time($appointmentTime);
        $startHm    = substr($startHms, 0, 5);
        $dur        = max(1, $durationMins);
        $endHm      = format_end_time_hm($startHms, $dur);
        $dateDisplay = date('d/m/Y', strtotime($appointmentDate));

        if ($requestedStaffId > 0) {
            // Khóa độc quyền đúng dòng chuyên viên theo khóa chính -> tuần tự hóa 100% request đồng thời, không deadlock
            $lockStaff = $pdo->prepare("SELECT id, full_name FROM staff WHERE id = :sid AND status = 1 FOR UPDATE");
            $lockStaff->execute([':sid' => $requestedStaffId]);
            $staffRow = $lockStaff->fetch(PDO::FETCH_ASSOC);

            if (!$staffRow) {
                return [
                    'ok'       => false,
                    'staff_id' => 0,
                    'conflict' => null,
                    'message'  => 'Chuyên viên bạn chọn hiện không khả dụng. Vui lòng chọn chuyên viên khác!'
                ];
            }

            $conflict = find_staff_time_conflict($pdo, $requestedStaffId, $appointmentDate, $startHms, $dur, $excludeAppointmentId);
            if ($conflict !== null) {
                $oldStartHm = substr((string)$conflict['appointment_time'], 0, 5);
                $oldEndHm   = substr((string)$conflict['end_time'], 0, 5);
                return [
                    'ok'       => false,
                    'staff_id' => 0,
                    'conflict' => $conflict,
                    'message'  => "Chuyên viên {$staffRow['full_name']} đã có lịch từ {$oldStartHm} đến {$oldEndHm} ngày {$dateDisplay} (giao thoa với khung giờ {$startHm}–{$endHm} bạn chọn). Vui lòng chọn chuyên viên khác hoặc đổi khung giờ!"
                ];
            }

            return [
                'ok'       => true,
                'staff_id' => $requestedStaffId,
                'conflict' => null,
                'message'  => ''
            ];
        }

        // Nhánh tự động sắp xếp thợ ($requestedStaffId === 0):
        // Khóa toàn bộ thợ đang hoạt động theo thứ tự id ASC (deterministic order -> tránh deadlock)
        $lockAll = $pdo->query("SELECT id, full_name FROM staff WHERE status = 1 ORDER BY id ASC FOR UPDATE");
        $activeStaff = $lockAll->fetchAll(PDO::FETCH_ASSOC);

        if (empty($activeStaff)) {
            return [
                'ok'       => false,
                'staff_id' => 0,
                'conflict' => null,
                'message'  => 'Hiện chưa có chuyên viên nào sẵn sàng phục vụ. Vui lòng liên hệ Salon!'
            ];
        }

        // Xáo trộn thứ tự ứng viên trong PHP để phân bổ đều lịch giữa các thợ rảnh
        $candidates = $activeStaff;
        shuffle($candidates);

        foreach ($candidates as $cand) {
            $candId = (int)$cand['id'];
            $conflict = find_staff_time_conflict($pdo, $candId, $appointmentDate, $startHms, $dur, $excludeAppointmentId);
            if ($conflict === null) {
                return [
                    'ok'       => true,
                    'staff_id' => $candId,
                    'conflict' => null,
                    'message'  => ''
                ];
            }
        }

        return [
            'ok'       => false,
            'staff_id' => 0,
            'conflict' => null,
            'message'  => "Khung giờ {$startHm}–{$endHm} ngày {$dateDisplay} tất cả chuyên viên đều đã kín lịch. Vui lòng chọn khung giờ khác!"
        ];
    }
}
