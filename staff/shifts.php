<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';

// Lấy thông tin thợ
try {
    $st_stmt = $pdo->prepare("SELECT * FROM staff WHERE id = :id LIMIT 1");
    $st_stmt->execute([':id' => $my_staff_id]);
    $my_profile = $st_stmt->fetch();
} catch (PDOException $e) {
    $my_profile = [];
}

$my_name = $my_profile['full_name'] ?? ($_SESSION['full_name'] ?? 'Chuyên viên');
$my_position = $my_profile['position'] ?? ($is_unlinked_staff ? 'Chưa liên kết hồ sơ thợ' : 'Chuyên viên làm đẹp');
$today = date('Y-m-d');

// =========================================================================
// XỬ LÝ NHÂN VIÊN XÁC NHẬN / ĐIỂM DANH VÀO CA TRỰC HÔM NAY
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'confirm_shift') {
        $shift_id = (int)($_POST['shift_id'] ?? 0);
        try {
            // Chỉ được xác nhận ca trực của CHÍNH MÌNH và vào ĐÚNG NGÀY HÔM NAY
            $chk = $pdo->prepare("SELECT id, status, work_date, confirmed_at FROM work_shifts WHERE id = :id AND staff_id = :sid LIMIT 1");
            $chk->execute([':id' => $shift_id, ':sid' => $my_staff_id]);
            $shift_data = $chk->fetch(PDO::FETCH_ASSOC);

            if (!$shift_data) {
                $message = "Không tìm thấy thông tin ca trực hoặc bạn không có quyền xác nhận!";
                $message_type = 'danger';
            } elseif ($shift_data['work_date'] !== $today) {
                if ($shift_data['work_date'] > $today) {
                    $message = "Ca trực này thuộc tương lai (" . date('d/m/Y', strtotime($shift_data['work_date'])) . "), chưa tới ngày làm việc nên không thể xác nhận trước!";
                } else {
                    $message = "Ca trực ngày " . date('d/m/Y', strtotime($shift_data['work_date'])) . " đã trôi qua trong quá khứ!";
                }
                $message_type = 'warning';
            } elseif (!empty($shift_data['confirmed_at'])) {
                $message = "Bạn đã bấm xác nhận vào ca hôm nay rồi (lúc " . date('H:i d/m/Y', strtotime($shift_data['confirmed_at'])) . ")!";
                $message_type = 'info';
            } else {
                $upd = $pdo->prepare("UPDATE work_shifts SET confirmed_at = NOW() WHERE id = :id");
                $upd->execute([':id' => $shift_id]);
                $message = "✨ Bạn đã xác nhận vào ca trực hôm nay thành công lúc " . date('H:i') . "! Chúc bạn một ngày làm việc hiệu quả và nhiều niềm vui.";
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $message = "Lỗi khi xác nhận ca trực: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Lấy danh sách ca trực của chính thợ này (F4.4)
$filter_time = $_GET['filter_time'] ?? 'this_month';
$where = ["w.staff_id = :sid"];
$params = [':sid' => $my_staff_id];

if ($filter_time === 'today') {
    $where[] = "w.work_date = :td";
    $params[':td'] = $today;
} elseif ($filter_time === 'this_week') {
    $where[] = "YEARWEEK(w.work_date, 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($filter_time === 'this_month') {
    $where[] = "MONTH(w.work_date) = MONTH(CURDATE()) AND YEAR(w.work_date) = YEAR(CURDATE())";
}

$where_sql = implode(' AND ', $where);

try {
    $sql = "
        SELECT w.* 
        FROM work_shifts w
        WHERE $where_sql
        ORDER BY w.work_date ASC, w.start_time ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Tính toán số liệu thống kê nhanh trong tháng này
    $stat_sql = "
        SELECT 
            COUNT(*) AS total_shifts,
            SUM(CASE WHEN work_date = :td THEN 1 ELSE 0 END) AS today_shifts,
            SUM(CASE WHEN work_date = :td AND confirmed_at IS NOT NULL THEN 1 ELSE 0 END) AS today_confirmed,
            SUM(CASE WHEN work_date > :td AND status = 1 THEN 1 ELSE 0 END) AS future_shifts,
            SUM(CASE WHEN work_date < :td AND status = 1 THEN 1 ELSE 0 END) AS past_shifts,
            SUM(CASE WHEN work_date < :td AND status = 1 AND confirmed_at IS NOT NULL THEN 1 ELSE 0 END) AS completed_shifts,
            SUM(CASE WHEN work_date < :td AND status = 1 AND confirmed_at IS NULL THEN 1 ELSE 0 END) AS missed_shifts,
            SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS leave_shifts
        FROM work_shifts
        WHERE staff_id = :sid 
          AND MONTH(work_date) = MONTH(CURDATE()) 
          AND YEAR(work_date) = YEAR(CURDATE())
    ";
    $stat_stmt = $pdo->prepare($stat_sql);
    $stat_stmt->execute([':sid' => $my_staff_id, ':td' => $today]);
    $stats = $stat_stmt->fetch(PDO::FETCH_ASSOC) ?: [
        'total_shifts'     => 0,
        'today_shifts'     => 0,
        'today_confirmed'  => 0,
        'future_shifts'    => 0,
        'past_shifts'      => 0,
        'completed_shifts' => 0,
        'missed_shifts'    => 0,
        'leave_shifts'     => 0,
    ];
} catch (PDOException $e) {
    error_log($e->getMessage());
    $shifts = [];
    $stats = ['total_shifts' => 0, 'today_shifts' => 0, 'today_confirmed' => 0, 'future_shifts' => 0, 'past_shifts' => 0, 'completed_shifts' => 0, 'missed_shifts' => 0, 'leave_shifts' => 0];
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lịch Ca Trực Của Tôi - Cổng Nhân Viên - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .table-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .stat-card {
            border-radius: 10px;
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
        .today-row {
            background-color: #fff9e6 !important;
            border-left: 4px solid #ffc107;
        }
    </style>
</head>

<body class="admin-layout">
    <?php require_once __DIR__ . '/_sidebar.php'; ?>

    <!-- NAVBAR DÀNH RIÊNG CHO NHÂN VIÊN -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="index.php">
                💈 <?= htmlspecialchars($cfg_salon_name) ?> <span class="badge bg-warning text-dark ms-1">Chuyên Viên</span>
            </a>

            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white-50" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Lịch Hẹn Của Tôi
                </a>
                <a class="nav-link text-white fw-semibold active" href="shifts.php">
                    <i class="bi bi-clock-history me-1"></i> Ca Trực Của Tôi
                </a>
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh Giá Của Khách
                </a>
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Năng Suất Cá Nhân
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Bảng Dịch Vụ & Giá
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <span class="text-light small d-none d-md-inline">
                    Xin chào, <strong><?= htmlspecialchars($my_name) ?></strong> 
                    <span class="badge bg-warning text-dark"><?= htmlspecialchars($my_position) ?></span>
                </span>
                <a href="../index.php" target="_blank" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-up-right"></i> Xem Website
                </a>
                <a href="../pages/logout.php" class="btn btn-danger btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Đăng xuất
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 py-4">

        <?php if (!empty($is_unlinked_staff)): ?>
            <div class="alert alert-warning border-start border-4 border-warning shadow-sm mb-4" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill fs-4 text-warning me-3"></i>
                    <div>
                        <h6 class="fw-bold mb-1">Tài khoản chưa được liên kết với Hồ sơ Chuyên viên / Thợ!</h6>
                        <p class="mb-0 small">
                            Tài khoản <strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong> hiện chưa được gán với hồ sơ thợ nào trong hệ thống nên chưa có lịch ca trực. 
                            Vui lòng liên hệ Quản trị viên (Admin) vào mục <strong>Quản lý Tài khoản (<code>/admin/users.php</code>)</strong> để chọn <em>"Liên Kết Hồ Sơ Thợ"</em> cho tài khoản của bạn.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- THÔNG BÁO FLASH MESSAGE -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi <?= $message_type === 'success' ? 'bi-check-circle-fill' : ($message_type === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill') ?> me-2"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TRANG -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-calendar-week text-primary me-2"></i>Lịch Ca Trực Của Tôi
                </h3>
                <p class="text-muted mb-0 small">
                    Theo dõi lịch làm việc tháng <?= date('m/Y') ?>, xác nhận vào ca hôm nay và xem ca phân công sắp tới
                </p>
            </div>
            <div class="mt-3 mt-md-0 d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                    <i class="bi bi-calendar-event me-1"></i> Hôm nay: <strong><?= date('d/m/Y') ?></strong>
                </span>
                <form method="GET" class="d-flex gap-2">
                    <select name="filter_time" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="today" <?= ($filter_time === 'today') ? 'selected' : '' ?>>📅 Chỉ xem Hôm nay</option>
                        <option value="this_week" <?= ($filter_time === 'this_week') ? 'selected' : '' ?>>Tuần này</option>
                        <option value="this_month" <?= ($filter_time === 'this_month') ? 'selected' : '' ?>>Tháng này (T<?= date('m/Y') ?>)</option>
                        <option value="all" <?= ($filter_time === 'all') ? 'selected' : '' ?>>Tất cả ca trực</option>
                    </select>
                </form>
            </div>
        </div>

        <!-- 4 THẺ THỐNG KÊ LOGIC THỜI GIAN THEO THÁNG -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-warning border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1 fw-bold">CA TRỰC HÔM NAY</p>
                            <h4 class="fw-bold mb-0 text-dark">
                                <?= $stats['today_shifts'] > 0 ? $stats['today_shifts'] . ' ca' : 'Không có ca' ?>
                            </h4>
                            <small class="<?= $stats['today_confirmed'] > 0 ? 'text-success' : 'text-danger' ?> fw-semibold">
                                <?= $stats['today_shifts'] > 0 ? ($stats['today_confirmed'] > 0 ? '✓ Đã vào ca' : '⏳ Chưa bấm xác nhận') : 'Nghỉ hôm nay' ?>
                            </small>
                        </div>
                        <div class="fs-1 text-warning"><i class="bi bi-calendar-check"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-info border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1 fw-bold">CA SẮP TỚI (TƯƠNG LAI)</p>
                            <h4 class="fw-bold mb-0 text-info"><?= $stats['future_shifts'] ?> <small class="fs-6 text-muted">ca</small></h4>
                            <small class="text-muted">Lịch dự kiến chưa tới ngày</small>
                        </div>
                        <div class="fs-1 text-info"><i class="bi bi-calendar-plus"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start <?= $stats['missed_shifts'] > 0 ? 'border-danger' : 'border-success' ?> border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1 fw-bold">ĐÃ QUA TRONG THÁNG</p>
                            <h4 class="fw-bold mb-0 text-success"><?= $stats['completed_shifts'] ?> <small class="fs-6 text-muted">có mặt</small></h4>
                            <?php if ($stats['missed_shifts'] > 0): ?>
                                <small class="text-danger fw-bold"><i class="bi bi-exclamation-circle me-1"></i><?= $stats['missed_shifts'] ?> ca vắng / quên check-in</small>
                            <?php else: ?>
                                <small class="text-muted">Chuyên cần đầy đủ 100%</small>
                            <?php endif; ?>
                        </div>
                        <div class="fs-1 <?= $stats['missed_shifts'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <i class="bi <?= $stats['missed_shifts'] > 0 ? 'bi-exclamation-triangle' : 'bi-check2-circle' ?>"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-secondary border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1 fw-bold">NGHỈ PHÉP / BẬN</p>
                            <h4 class="fw-bold mb-0 text-secondary"><?= $stats['leave_shifts'] ?> <small class="fs-6 text-muted">ngày</small></h4>
                            <small class="text-muted">Đăng ký nghỉ / block time</small>
                        </div>
                        <div class="fs-1 text-secondary"><i class="bi bi-calendar-x"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BẢNG CA TRỰC -->
        <div class="card table-card bg-white">
            <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-list-check me-2 text-primary"></i>Danh Sách Ca Làm Việc (<?= count($shifts) ?> ca)
                </h5>
                <small class="text-muted">
                    <i class="bi bi-info-circle me-1"></i>Ca hôm nay cần bấm <strong>Xác Nhận Vào Ca</strong> khi bắt đầu làm việc
                </small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Ngày Làm Việc</th>
                                <th>Khung Giờ Làm</th>
                                <th>Thời Gian</th>
                                <th>Ghi Chú Phân Công</th>
                                <th>Trạng Thái Ca</th>
                                <th class="text-center" style="width: 220px;">Thao Tác / Điểm Danh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shifts)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-calendar-x fs-2 d-block mb-2 text-secondary"></i>
                                        Bạn chưa có ca trực nào được phân công trong khoảng thời gian đã chọn.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $idx = 1; foreach ($shifts as $s): ?>
                                    <?php 
                                        $w_date = $s['work_date'] ?? '';
                                        $is_today = ($w_date === $today);
                                        $is_future = ($w_date > $today);
                                        $is_past = ($w_date < $today);
                                        $is_confirmed = !empty($s['confirmed_at']);
                                        $duration_min = (strtotime($s['end_time']) - strtotime($s['start_time'])) / 60;
                                        $hours = floor($duration_min / 60);
                                        $mins = $duration_min % 60;
                                    ?>
                                    <tr class="<?= $is_today ? 'today-row' : '' ?>">
                                        <td class="text-muted fw-bold"><?= $idx++ ?></td>
                                        <td>
                                            <div class="fw-bold <?= $is_today ? 'text-primary' : 'text-dark' ?>">
                                                <?= date('d/m/Y', strtotime($w_date)) ?>
                                                <?php if ($is_today): ?>
                                                    <span class="badge bg-warning text-dark ms-1"><i class="bi bi-star-fill me-1"></i>Hôm nay</span>
                                                <?php elseif ($is_future): ?>
                                                    <span class="badge bg-light text-secondary border ms-1">Sắp tới</span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted ms-1">Đã qua</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted">
                                                <?= match ((string)date('N', strtotime($w_date))) {
                                                    '1' => 'Thứ Hai',
                                                    '2' => 'Thứ Ba',
                                                    '3' => 'Thứ Tư',
                                                    '4' => 'Thứ Năm',
                                                    '5' => 'Thứ Sáu',
                                                    '6' => 'Thứ Bảy',
                                                    '7' => 'Chủ Nhật',
                                                    default => ''
                                                } ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border p-2 fs-6">
                                                <i class="bi bi-clock me-1 text-primary"></i>
                                                <?= substr($s['start_time'], 0, 5) ?> - <?= substr($s['end_time'], 0, 5) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?= $hours ?> giờ <?= $mins > 0 ? "$mins phút" : "" ?></strong>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($s['note'] ?? 'Ca làm việc tiêu chuẩn') ?>
                                        </td>
                                        <td>
                                            <?php if ((int)$s['status'] === 0): ?>
                                                <!-- TRƯỜNG HỢP NGHỈ PHÉP -->
                                                <span class="badge bg-secondary">
                                                    <i class="bi bi-pause-circle me-1"></i> Nghỉ phép / Đăng ký bận
                                                </span>
                                            <?php elseif ($is_today): ?>
                                                <!-- CA HÔM NAY -->
                                                <?php if ($is_confirmed): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle py-1 px-2">
                                                        <i class="bi bi-check-circle-fill me-1"></i> Đã vào ca (<?= date('H:i', strtotime($s['confirmed_at'])) ?>)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark py-1 px-2">
                                                        <i class="bi bi-hourglass-split me-1"></i> Chờ xác nhận vào ca
                                                    </span>
                                                <?php endif; ?>
                                            <?php elseif ($is_future): ?>
                                                <!-- CA TƯƠNG LAI: CHƯA ĐẾN NGÀY -->
                                                <span class="badge bg-info-subtle text-info border border-info-subtle py-1 px-2">
                                                    <i class="bi bi-calendar-event me-1"></i> Lịch dự kiến (Chưa tới ngày)
                                                </span>
                                            <?php else: ?>
                                                <!-- CA QUÁ KHỨ: ĐÃ KẾT THÚC -->
                                                <?php if ($is_confirmed): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle py-1 px-2">
                                                        <i class="bi bi-check2-all me-1"></i> Đã hoàn thành (Có mặt <?= date('H:i', strtotime($s['confirmed_at'])) ?>)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-1 px-2" title="Bạn không điểm danh vào ca trực ngày này">
                                                        <i class="bi bi-x-circle me-1"></i> Không điểm danh (Vắng ca)
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($is_today && (int)$s['status'] === 1): ?>
                                                <?php if (!$is_confirmed): ?>
                                                    <!-- NÚT BẤM XÁC NHẬN CHO CA HÔM NAY -->
                                                    <form method="POST" action="shifts.php" class="d-inline" onsubmit="return confirm('Xác nhận bạn đã có mặt và bắt đầu ca trực hôm nay (<?= date('d/m/Y') ?>)?');">
                                                        <input type="hidden" name="action" value="confirm_shift">
                                                        <input type="hidden" name="shift_id" value="<?= $s['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-success fw-bold shadow-sm px-3">
                                                            <i class="bi bi-check-circle-fill me-1"></i> Xác Nhận Vào Ca
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="badge bg-success px-3 py-2">
                                                        <i class="bi bi-shield-check me-1"></i> Đã điểm danh trực
                                                    </span>
                                                <?php endif; ?>
                                            <?php elseif ($is_future): ?>
                                                <span class="text-muted small fst-italic">
                                                    <i class="bi bi-clock me-1"></i> Chờ đến ngày trực
                                                </span>
                                            <?php else: ?>
                                                <?php if ($is_confirmed): ?>
                                                    <span class="text-success small fw-semibold">
                                                        <i class="bi bi-check2-circle me-1"></i> Đã hoàn tất
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-danger small fw-semibold" title="Ca trực đã kết thúc nhưng bạn không xác nhận vào ca">
                                                        <i class="bi bi-exclamation-triangle me-1"></i> Bỏ lỡ điểm danh
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
