<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';

if (!empty($_SESSION['staff_access_denied_msg'])) {
    $message = $_SESSION['staff_access_denied_msg'];
    $message_type = 'danger';
    unset($_SESSION['staff_access_denied_msg']);
}

// Lấy thông tin hồ sơ của chính nhân viên này
try {
    $st_stmt = $pdo->prepare("SELECT * FROM staff WHERE id = :id LIMIT 1");
    $st_stmt->execute([':id' => $my_staff_id]);
    $my_profile = $st_stmt->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $my_profile = [];
}

$my_name = $my_profile['full_name'] ?? ($_SESSION['full_name'] ?? 'Chuyên viên');
$my_position = $my_profile['position'] ?? ($is_unlinked_staff ? 'Chưa liên kết hồ sơ thợ' : 'Chuyên viên làm đẹp');

// =========================================================================
// AJAX TRA CỨU NHẬT KÝ ĐƠN HÀNG (AUDIT LOG - F3.7)
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_logs') {
    header('Content-Type: application/json; charset=utf-8');
    $app_id = (int)($_GET['appointment_id'] ?? 0);
    try {
        $stmt = $pdo->prepare("
            SELECT l.* 
            FROM appointment_logs l
            JOIN appointments a ON l.appointment_id = a.id
            WHERE l.appointment_id = :id AND a.staff_id = :sid
            ORDER BY l.id ASC
        ");
        $stmt->execute([':id' => $app_id, ':sid' => $my_staff_id]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// XỬ LÝ CẬP NHẬT TIẾN ĐỘ PHỤC VỤ (F3.2, F3.3)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'update_progress') {
        $app_id     = (int)($_POST['appointment_id'] ?? 0);
        $new_status = trim($_POST['new_status'] ?? '');
        $note       = trim($_POST['note'] ?? '');

        // Nhân viên chỉ được cập nhật tiến độ sang 'in_progress' (Bắt đầu làm) hoặc 'completed' (Hoàn tất)
        $valid_progress = ['in_progress', 'completed'];

        if ($app_id > 0 && in_array($new_status, $valid_progress, true)) {
            try {
                // Kiểm tra xem đơn này có đúng là phân công cho nhân viên này không
                $chk = $pdo->prepare("SELECT status FROM appointments WHERE id = :id AND staff_id = :sid LIMIT 1");
                $chk->execute([':id' => $app_id, ':sid' => $my_staff_id]);
                $cur_status = $chk->fetchColumn();

                if ($cur_status) {
                    $pdo->beginTransaction();
                    $upd = $pdo->prepare("UPDATE appointments SET status = :status WHERE id = :id");
                    $upd->execute([':status' => $new_status, ':id' => $app_id]);

                    $status_label = ($new_status === 'in_progress') ? 'Bắt đầu phục vụ khách' : 'Đã hoàn thành ca dịch vụ';
                    $log_note = !empty($note) ? $note : $status_label;

                    $log_stmt = $pdo->prepare("
                        INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note)
                        VALUES (:id, :action, :old, :new, :by, :note)
                    ");
                    $log_stmt->execute([
                        ':id'     => $app_id,
                        ':action' => $status_label,
                        ':old'    => $cur_status,
                        ':new'    => $new_status,
                        ':by'     => $my_name . ' (Thợ)',
                        ':note'   => $log_note
                    ]);

                    $pdo->commit();
                    $message = "Đã cập nhật tiến độ lịch hẹn #$app_id sang [" . strtoupper($new_status) . "] thành công!";
                } else {
                    $message = "Bạn không có quyền cập nhật lịch hẹn của chuyên viên khác!";
                    $message_type = 'danger';
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = "Lỗi khi cập nhật tiến độ: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    } elseif ($action === 'confirm_shift') {
        $shift_id = (int)($_POST['shift_id'] ?? 0);
        $today = date('Y-m-d');
        try {
            $chk = $pdo->prepare("SELECT id, status, work_date, confirmed_at FROM work_shifts WHERE id = :id AND staff_id = :sid AND work_date = :td LIMIT 1");
            $chk->execute([':id' => $shift_id, ':sid' => $my_staff_id, ':td' => $today]);
            $shift_data = $chk->fetch(PDO::FETCH_ASSOC);

            if ($shift_data && empty($shift_data['confirmed_at'])) {
                $pdo->prepare("UPDATE work_shifts SET confirmed_at = NOW() WHERE id = :id")->execute([':id' => $shift_id]);
                $message = "✨ Bạn đã xác nhận vào ca trực hôm nay thành công lúc " . date('H:i') . "! Chúc bạn làm việc hiệu quả.";
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }
    }
}

// =========================================================================
// THỐNG KÊ NHANH CHO NHÂN VIÊN
// =========================================================================
$today = date('Y-m-d');
try {
    $stat_today = (int)$pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :sid AND appointment_date = :td")->execute([':sid' => $my_staff_id, ':td' => $today]) ? $pdo->query("SELECT FOUND_ROWS()")->fetchColumn() : 0;
    
    // Thống kê chính xác bằng COUNT query
    $s_today_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :sid AND appointment_date = :td");
    $s_today_stmt->execute([':sid' => $my_staff_id, ':td' => $today]);
    $stat_today = (int)$s_today_stmt->fetchColumn();

    $s_wait_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :sid AND status IN ('pending', 'confirmed') AND appointment_date >= :td");
    $s_wait_stmt->execute([':sid' => $my_staff_id, ':td' => $today]);
    $stat_wait = (int)$s_wait_stmt->fetchColumn();

    $s_prog_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :sid AND status = 'in_progress'");
    $s_prog_stmt->execute([':sid' => $my_staff_id]);
    $stat_in_progress = (int)$s_prog_stmt->fetchColumn();

    $s_done_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE staff_id = :sid AND status = 'completed'");
    $s_done_stmt->execute([':sid' => $my_staff_id]);
    $stat_completed = (int)$s_done_stmt->fetchColumn();

    // Điểm đánh giá sao trung bình của thợ
    $rev_stmt = $pdo->prepare("SELECT AVG(rating) as avg_rating, COUNT(id) as total_rev FROM reviews WHERE staff_id = :sid AND status = 'approved'");
    $rev_stmt->execute([':sid' => $my_staff_id]);
    $rev_info = $rev_stmt->fetch();
    $my_total_reviews = (int)($rev_info['total_rev'] ?? 0);
    $my_rating = ($my_total_reviews > 0 && $rev_info['avg_rating']) ? round((float)$rev_info['avg_rating'], 1) : 0.0;

    // Ca trực hôm nay của thợ (F4.4)
    $today_shift_stmt = $pdo->prepare("SELECT * FROM work_shifts WHERE staff_id = :sid AND work_date = :td LIMIT 1");
    $today_shift_stmt->execute([':sid' => $my_staff_id, ':td' => $today]);
    $my_today_shift = $today_shift_stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $stat_today = $stat_wait = $stat_in_progress = $stat_completed = 0;
    $my_rating = 0.0;
    $my_total_reviews = 0;
    $my_today_shift = null;
}

// =========================================================================
// TÌM KIẾM, LỌC, SẮP XẾP, PHÂN TRANG (CHUẨN .SKILL)
// =========================================================================
$search_q       = trim($_GET['q'] ?? '');
$filter_status  = trim($_GET['status'] ?? 'all');
$filter_date    = trim($_GET['date_range'] ?? 'all');
$sort_by        = trim($_GET['sort'] ?? 'time_asc');
$page           = max(1, (int)($_GET['page'] ?? 1));
$per_page_param = trim($_GET['per_page'] ?? '10');

// Điều kiện lọc: BẮT BUỘC CHỈ LẤY LỊCH CỦA CHÍNH NHÂN VIÊN NÀY
$where_clauses = ["a.staff_id = :my_staff_id"];
$params = [':my_staff_id' => $my_staff_id];

if (!empty($search_q)) {
    $where_clauses[] = "(a.customer_name LIKE :q OR a.customer_phone LIKE :q OR a.id = :qid)";
    $params[':q'] = "%$search_q%";
    $params[':qid'] = (int)preg_replace('/[^0-9]/', '', $search_q);
}

if ($filter_status !== 'all' && in_array($filter_status, ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'], true)) {
    $where_clauses[] = "a.status = :status";
    $params[':status'] = $filter_status;
}

if ($filter_date === 'today') {
    $where_clauses[] = "a.appointment_date = :td";
    $params[':td'] = $today;
} elseif ($filter_date === 'tomorrow') {
    $where_clauses[] = "a.appointment_date = :tmr";
    $params[':tmr'] = date('Y-m-d', strtotime('+1 day'));
} elseif ($filter_date === 'next_7_days') {
    $where_clauses[] = "a.appointment_date BETWEEN :d_from AND :d_to";
    $params[':d_from'] = $today;
    $params[':d_to']   = date('Y-m-d', strtotime('+7 days'));
}

$where_sql = implode(' AND ', $where_clauses);

// Sắp xếp
$order_sql = match ($sort_by) {
    'date_desc' => 'a.appointment_date DESC, a.appointment_time DESC',
    'id_desc'   => 'a.id DESC',
    default     => 'a.appointment_date ASC, a.appointment_time ASC'
};

// Đếm tổng số đơn
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE $where_sql");
    $count_stmt->execute($params);
    $total_records = (int)$count_stmt->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $total_records = 0;
}

// Phân trang
if ($per_page_param === 'all') {
    $limit = $total_records > 0 ? $total_records : 1000;
    $total_pages = 1;
    $offset = 0;
} else {
    $limit = in_array((int)$per_page_param, [10, 20, 50], true) ? (int)$per_page_param : 10;
    $total_pages = max(1, (int)ceil($total_records / $limit));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $limit;
}

// Lấy danh sách lịch hẹn
try {
    $sql_app = "
        SELECT 
            a.*,
            COALESCE((
                SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                FROM appointment_services aps 
                JOIN services srv ON aps.service_id = srv.id 
                WHERE aps.appointment_id = a.id
            ), s.name, 'Dịch vụ') AS service_names
        FROM appointments a
        LEFT JOIN services s ON a.service_id = s.id
        WHERE $where_sql
        ORDER BY $order_sql
        LIMIT $limit OFFSET $offset
    ";
    $stmt_app = $pdo->prepare($sql_app);
    $stmt_app->execute($params);
    $appointments = $stmt_app->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $appointments = [];
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cổng Nhân Viên - Lịch Hẹn Được Phân Công - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .stat-card {
            border: none;
            border-radius: 12px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.06);
        }
        .table-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .badge-pending { background-color: #ffc107; color: #212529; }
        .badge-confirmed { background-color: #0d6efd; color: #fff; }
        .badge-in_progress { background-color: #0dcaf0; color: #000; }
        .badge-completed { background-color: #198754; color: #fff; }
        .badge-cancelled { background-color: #6c757d; color: #fff; }
    </style>
</head>

<body class="admin-layout">
    <?php require_once __DIR__ . '/_sidebar.php'; ?>

    <!-- NAVBAR DÀNH RIÊNG CHO NHÂN VIÊN (STAFF PORTAL) -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="index.php">
                💈 <?= htmlspecialchars($cfg_salon_name) ?> <span class="badge bg-warning text-dark ms-1">Chuyên Viên</span>
            </a>

            <!-- Menu dành riêng cho Nhân viên -->
            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white fw-semibold active" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Lịch Hẹn Của Tôi
                </a>
                <a class="nav-link text-white-50" href="shifts.php">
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
                <!-- Chuông thông báo thời gian thực khi có khách gán thợ (M6 - F6.5) -->
                <button type="button" class="btn btn-outline-light btn-sm position-relative" id="testChimeBtn" title="Bấm để thử chuông thông báo">
                    <i class="bi bi-bell-fill text-warning"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navbarNotifBadge" style="display:none;">0</span>
                </button>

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
                            Tài khoản <strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong> hiện chưa được gán với hồ sơ thợ nào trong hệ thống. 
                            Vui lòng liên hệ Quản trị viên (Admin) vào mục <strong>Quản lý Tài khoản (<code>/admin/users.php</code>)</strong> để chọn <em>"Liên Kết Hồ Sơ Thợ"</em> cho tài khoản của bạn.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- THÔNG BÁO FLASH MESSAGE -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi <?= ($message_type === 'success') ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TRANG -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-person-workspace text-primary me-2"></i>Bàn Làm Việc Nhân Viên
                </h3>
                <p class="text-muted mb-0 small">
                    Theo dõi lịch hẹn được phân công cho <strong><?= htmlspecialchars($my_name) ?></strong> và cập nhật tiến độ phục vụ khách hàng (F3.2, F3.3)
                </p>
            </div>
            <div class="d-flex align-items-center gap-2 mt-3 mt-md-0">
                <span class="badge bg-light text-dark border p-2">
                    <i class="bi bi-calendar-event text-primary me-1"></i> Hôm nay: <strong><?= date('d/m/Y') ?></strong>
                </span>
            </div>
        </div>

        <!-- BANNER THÔNG TIN CA TRỰC HÔM NAY (F4.4) -->
        <?php if ($my_today_shift): ?>
            <?php 
                $is_shift_confirmed = !empty($my_today_shift['confirmed_at']);
                $shift_time_str = substr($my_today_shift['start_time'], 0, 5) . ' - ' . substr($my_today_shift['end_time'], 0, 5);
            ?>
            <?php if ((int)$my_today_shift['status'] === 1): ?>
                <?php if (!$is_shift_confirmed): ?>
                    <div class="alert alert-warning border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center p-3 mb-4 rounded-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="fs-2 text-warning"><i class="bi bi-bell-fill"></i></div>
                            <div>
                                <h6 class="fw-bold mb-1 text-dark">Bạn có ca trực hôm nay: <?= $shift_time_str ?></h6>
                                <p class="mb-0 small text-muted">Vui lòng bấm nút xác nhận khi bạn đã có mặt tại salon để bắt đầu làm việc.</p>
                            </div>
                        </div>
                        <div class="mt-2 mt-md-0">
                            <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Xác nhận bạn đã có mặt và bắt đầu ca trực hôm nay?');">
                                <input type="hidden" name="action" value="confirm_shift">
                                <input type="hidden" name="shift_id" value="<?= $my_today_shift['id'] ?>">
                                <button type="submit" class="btn btn-success fw-bold shadow-sm px-4">
                                    <i class="bi bi-check-circle-fill me-1"></i> Xác Nhận Vào Ca
                                </button>
                            </form>
                            <a href="shifts.php" class="btn btn-outline-dark btn-sm ms-2">Xem lịch ca</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success-subtle border border-success-subtle shadow-sm d-flex justify-content-between align-items-center p-3 mb-4 rounded-3">
                        <div class="d-flex align-items-center gap-2 text-success">
                            <i class="bi bi-check-circle-fill fs-4"></i>
                            <div>
                                <strong>Đang trong ca trực hôm nay (<?= $shift_time_str ?>)</strong>: Đã xác nhận điểm danh lúc <strong><?= date('H:i', strtotime($my_today_shift['confirmed_at'])) ?></strong>.
                            </div>
                        </div>
                        <a href="shifts.php" class="btn btn-sm btn-outline-success">Chi tiết ca trực</a>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert alert-secondary border-0 shadow-sm d-flex justify-content-between align-items-center p-3 mb-4 rounded-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-info-circle fs-4"></i>
                        <div>Hôm nay bạn được ghi nhận <strong>Nghỉ phép / Đăng ký bận</strong>.</div>
                    </div>
                    <a href="shifts.php" class="btn btn-sm btn-outline-secondary">Xem ca khác</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- THỐNG KÊ NHANH CỦA CHUYÊN VIÊN -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Ca Hẹn Hôm Nay</div>
                            <div class="fs-4 fw-bold text-dark mt-1"><?= $stat_today ?></div>
                        </div>
                        <div class="p-3 bg-light rounded-circle text-primary fs-4">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Lịch Chờ Phục Vụ</div>
                            <div class="fs-4 fw-bold text-warning mt-1"><?= $stat_wait ?></div>
                        </div>
                        <div class="p-3 bg-warning-subtle rounded-circle text-warning fs-4">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Đang Thực Hiện</div>
                            <div class="fs-4 fw-bold text-info mt-1"><?= $stat_in_progress ?></div>
                        </div>
                        <div class="p-3 bg-info-subtle rounded-circle text-info fs-4">
                            <i class="bi bi-scissors"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Điểm Đánh Giá Sao</div>
                            <div class="fs-4 fw-bold <?= $my_total_reviews > 0 ? 'text-success' : 'text-secondary' ?> mt-1">
                                ⭐ <?= number_format((float)$my_rating, 1) ?>
                                <small class="text-muted fs-6">
                                    <?= $my_total_reviews > 0 ? '(' . $my_total_reviews . ' lượt)' : '(Chưa có đánh giá)' ?>
                                </small>
                            </div>
                        </div>
                        <div class="p-3 bg-success-subtle rounded-circle text-success fs-4">
                            <i class="bi bi-star-fill"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BẢNG LỊCH HẸN VỚI TÌM KIẾM, BỘ LỌC, SẮP XẾP, PHÂN TRANG (CHUẨN .SKILL) -->
        <div class="card table-card bg-white">
            <div class="card-body p-3 p-md-4">

                <!-- THANH TÌM KIẾM & BỘ LỌC -->
                <form method="GET" action="index.php" class="row g-2 mb-3 align-items-center">
                    <div class="col-md-4 col-sm-12">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-muted"></i>
                            </span>
                            <input type="text" name="q" class="form-control border-start-0 ps-0" 
                                   placeholder="Tìm tên khách, SĐT, #mã đơn..." 
                                   value="<?= htmlspecialchars($search_q) ?>">
                        </div>
                    </div>

                    <!-- Lọc thời gian -->
                    <div class="col-md-2 col-6">
                        <select name="date_range" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= ($filter_date === 'all') ? 'selected' : '' ?>>-- Mọi ngày hẹn --</option>
                            <option value="today" <?= ($filter_date === 'today') ? 'selected' : '' ?>>📅 Hôm nay</option>
                            <option value="tomorrow" <?= ($filter_date === 'tomorrow') ? 'selected' : '' ?>>Ngày mai</option>
                            <option value="next_7_days" <?= ($filter_date === 'next_7_days') ? 'selected' : '' ?>>7 ngày tới</option>
                        </select>
                    </div>

                    <!-- Lọc trạng thái -->
                    <div class="col-md-2 col-6">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= ($filter_status === 'all') ? 'selected' : '' ?>>-- Trạng thái --</option>
                            <option value="pending" <?= ($filter_status === 'pending') ? 'selected' : '' ?>>Chờ duyệt</option>
                            <option value="confirmed" <?= ($filter_status === 'confirmed') ? 'selected' : '' ?>>Đã duyệt</option>
                            <option value="in_progress" <?= ($filter_status === 'in_progress') ? 'selected' : '' ?>>Đang làm</option>
                            <option value="completed" <?= ($filter_status === 'completed') ? 'selected' : '' ?>>Hoàn tất</option>
                        </select>
                    </div>

                    <!-- Sắp xếp -->
                    <div class="col-md-2 col-6">
                        <select name="sort" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="time_asc" <?= ($sort_by === 'time_asc') ? 'selected' : '' ?>>Giờ hẹn sớm nhất</option>
                            <option value="date_desc" <?= ($sort_by === 'date_desc') ? 'selected' : '' ?>>Mới nhất</option>
                            <option value="id_desc" <?= ($sort_by === 'id_desc') ? 'selected' : '' ?>>ID giảm dần</option>
                        </select>
                    </div>

                    <!-- Phân trang -->
                    <div class="col-md-1 col-3">
                        <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="10" <?= ($per_page_param === '10') ? 'selected' : '' ?>>10 / tr</option>
                            <option value="20" <?= ($per_page_param === '20') ? 'selected' : '' ?>>20 / tr</option>
                            <option value="all" <?= ($per_page_param === 'all') ? 'selected' : '' ?>>Tất cả</option>
                        </select>
                    </div>

                    <div class="col-md-1 col-3 text-end">
                        <a href="index.php" class="btn btn-outline-secondary btn-sm w-100" title="Đặt lại bộ lọc">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    </div>
                </form>

                <!-- BẢNG LỊCH HẸN -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 60px;">Mã</th>
                                <th>Khách Hàng</th>
                                <th>Dịch Vụ Thực Hiện</th>
                                <th>Tổng Tiền</th>
                                <th>Thời Gian Hẹn</th>
                                <th>Ghi Chú Khách</th>
                                <th>Trạng Thái</th>
                                <th class="text-center" style="width: 220px;">Cập Nhật Tiến Độ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($appointments)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="bi bi-calendar2-check fs-2 d-block mb-2 text-secondary"></i>
                                        Không có lịch hẹn nào được phân công phù hợp với bộ lọc hiện tại.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($appointments as $app): ?>
                                    <tr>
                                        <td class="fw-bold text-muted">#<?= $app['id'] ?></td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($app['customer_name']) ?></div>
                                            <div class="small text-muted"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($app['customer_phone']) ?></div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-primary"><?= htmlspecialchars($app['service_names']) ?></div>
                                            <small class="text-muted"><i class="bi bi-clock me-1"></i><?= $app['total_duration'] ?> phút</small>
                                        </td>
                                        <td class="text-nowrap">
                                            <div class="fw-bold text-success">
                                                <?= number_format((float)($app['total_price'] ?? 0), 0, ',', '.') ?> đ
                                            </div>
                                        </td>
                                        <td>
                                            <div class="fw-bold"><?= date('d/m/Y', strtotime($app['appointment_date'])) ?></div>
                                            <div class="badge bg-light text-dark border">
                                                <i class="bi bi-alarm me-1 text-primary"></i><?= substr($app['appointment_time'], 0, 5) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if (!empty($app['note'])): ?>
                                                <small class="text-muted fst-italic">"<?= htmlspecialchars($app['note']) ?>"</small>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $app_dt_ts = strtotime($app['appointment_date'] . ' ' . $app['appointment_time']);
                                            $is_past = ($app_dt_ts < time());
                                            ?>
                                            <?php if ($app['status'] === 'pending' && $is_past): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle p-2">
                                                    <i class="bi bi-clock-history me-1"></i>Đã quá hạn
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-<?= $app['status'] ?> p-2">
                                                    <?= match ($app['status']) {
                                                        'pending'     => 'Chờ duyệt',
                                                        'confirmed'   => 'Đã duyệt',
                                                        'in_progress' => 'Đang làm',
                                                        'completed'   => 'Hoàn tất',
                                                        'cancelled'   => 'Đã hủy',
                                                        default       => $app['status']
                                                    } ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <!-- Nút Bắt đầu làm (in_progress) (F3.2) -->
                                                <?php if (in_array($app['status'], ['pending', 'confirmed'], true) && !$is_past): ?>
                                                    <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Bắt đầu thực hiện phục vụ cho đơn #<?= $app['id'] ?>?');">
                                                        <input type="hidden" name="action" value="update_progress">
                                                        <input type="hidden" name="appointment_id" value="<?= $app['id'] ?>">
                                                        <input type="hidden" name="new_status" value="in_progress">
                                                        <button type="submit" class="btn btn-info btn-sm text-dark fw-semibold" title="Bắt đầu phục vụ">
                                                            <i class="bi bi-play-fill"></i> Bắt đầu làm
                                                        </button>
                                                    </form>
                                                <?php elseif ($is_past && in_array($app['status'], ['pending', 'confirmed'], true)): ?>
                                                    <span class="text-muted small fst-italic">Lịch đã quá hạn</span>
                                                <?php endif; ?>

                                                <!-- Nút Hoàn thành (completed) (F3.3) -->
                                                <?php if ($app['status'] === 'in_progress'): ?>
                                                    <?php
                                                    $app_price_fmt = number_format((float)($app['total_price'] ?? 0), 0, ',', '.') . ' đ';
                                                    $app_date_fmt  = date('d/m/Y', strtotime($app['appointment_date']));
                                                    $is_future_date = ($app['appointment_date'] > $today);
                                                    ?>
                                                    <button type="button"
                                                            class="btn btn-success btn-sm fw-semibold open-complete-modal-btn"
                                                            title="Hoàn tất ca"
                                                            data-app-id="<?= (int)$app['id'] ?>"
                                                            data-customer="<?= htmlspecialchars($app['customer_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-services="<?= htmlspecialchars($app['service_names'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-price="<?= htmlspecialchars($app_price_fmt, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-app-date="<?= htmlspecialchars($app_date_fmt, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-is-future="<?= $is_future_date ? '1' : '0' ?>">
                                                        <i class="bi bi-check2-circle"></i> Hoàn tất
                                                    </button>
                                                <?php endif; ?>

                                                <?php if ($app['status'] === 'completed'): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle p-2">
                                                        <i class="bi bi-check-all me-1"></i> Đã xong ca
                                                    </span>
                                                <?php endif; ?>

                                                <!-- Nút xem Audit Log (F3.7) -->
                                                <button type="button" class="btn btn-outline-secondary btn-sm" title="Xem nhật ký đơn" 
                                                        onclick="viewAppLogs(<?= $app['id'] ?>)">
                                                    <i class="bi bi-journal-text"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PHÂN TRANG -->
                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-3 border-top text-muted small">
                    <div>
                        Hiển thị <strong><?= count($appointments) ?></strong> / <strong><?= number_format($total_records) ?></strong> ca hẹn của bạn
                        (Trang <strong><?= $page ?></strong> / <strong><?= $total_pages ?></strong>)
                    </div>

                    <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">« Trước</a>
                                </li>
                                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                    <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Sau »</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>

            </div>
        </div>

    </div>

    <!-- MODAL CẢNH BÁO XÁC NHẬN HOÀN THÀNH CA & CHỐT DOANH THU -->
    <div class="modal fade" id="confirmCompleteModal" tabindex="-1" aria-labelledby="confirmCompleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold" id="confirmCompleteModalLabel">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>Cảnh Báo Xác Nhận Hoàn Thành Ca
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <form method="POST" action="index.php" id="confirmCompleteForm">
                    <input type="hidden" name="action" value="update_progress">
                    <input type="hidden" name="appointment_id" id="completeModalAppId" value="">
                    <input type="hidden" name="new_status" value="completed">
                    <div class="modal-body p-4">
                        <div class="text-center mb-3">
                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning mb-2" style="width: 60px; height: 60px;">
                                <i class="bi bi-cash-coin fs-2"></i>
                            </span>
                            <h5 class="fw-bold text-dark mb-1">Xác nhận hoàn thành đơn #<span id="completeModalIdText"></span>?</h5>
                        </div>

                        <div class="bg-light rounded-3 p-3 border mb-3 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Khách hàng:</span>
                                <strong id="completeModalCustomer" class="text-dark"></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Dịch vụ:</span>
                                <span id="completeModalServices" class="text-primary fw-semibold text-end ms-2"></span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Ngày hẹn / Xác thực:</span>
                                <span><strong id="completeModalAppDate"></strong> (Hôm nay: <?= date('d/m/Y') ?>)</span>
                            </div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-bold text-dark">Tổng tiền hóa đơn:</span>
                                <span id="completeModalPrice" class="fs-5 fw-bold text-success"></span>
                            </div>
                        </div>

                        <div class="alert alert-warning border-warning mb-0 small" role="alert">
                            <i class="bi bi-exclamation-circle-fill me-1"></i>
                            <strong>Lưu ý doanh thu:</strong> Khi bấm <strong>Xác nhận hoàn tất</strong>, đơn hàng sẽ được chốt trạng thái hoàn thành và hệ thống sẽ xác thực ghi nhận doanh thu hóa đơn <strong><span id="completeModalPriceNote"></span></strong> (ghi nhận theo ngày thực hiện hiện tại/lịch hẹn và không thể hoàn tác).
                        </div>
                        <div id="completeModalFutureWarn" class="alert alert-danger mt-2 mb-0 small d-none" role="alert">
                            <i class="bi bi-calendar-event me-1"></i>
                            <strong>Chú ý:</strong> Ca này có ngày hẹn ở tương lai (<span id="completeModalFutureDate"></span>). Hãy kiểm tra kỹ trước khi chốt hoàn thành sớm!
                        </div>
                    </div>
                    <div class="modal-footer justify-content-center border-top-0 pb-4 pt-0 gap-2">
                        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                            <i class="bi bi-x-lg me-1"></i>Hủy bỏ
                        </button>
                        <button type="submit" class="btn btn-success fw-bold px-4">
                            <i class="bi bi-check2-circle me-1"></i>Xác Nhận Hoàn Tất Ca
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL XEM AUDIT LOG ĐƠN HÀNG (F3.7) -->
    <div class="modal fade" id="auditLogModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-clock-history me-2"></i>Nhật Ký Tiến Độ Đơn #<span id="logAppId"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="logContent" class="p-3">
                        <div class="text-center py-3"><div class="spinner-border text-primary"></div></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Realtime Notifications Chime JS (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

    <script>
        // Modal Warning xác nhận Hoàn thành ca & chốt doanh thu
        (function () {
            const modalEl = document.getElementById('confirmCompleteModal');
            if (!modalEl) return;
            const modal = new bootstrap.Modal(modalEl);

            document.querySelectorAll('.open-complete-modal-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const appId = btn.getAttribute('data-app-id');
                    const customer = btn.getAttribute('data-customer');
                    const services = btn.getAttribute('data-services');
                    const price = btn.getAttribute('data-price');
                    const appDate = btn.getAttribute('data-app-date');
                    const isFuture = btn.getAttribute('data-is-future') === '1';

                    document.getElementById('completeModalAppId').value = appId;
                    document.getElementById('completeModalIdText').textContent = appId;
                    document.getElementById('completeModalCustomer').textContent = customer;
                    document.getElementById('completeModalServices').textContent = services;
                    document.getElementById('completeModalPrice').textContent = price;
                    document.getElementById('completeModalPriceNote').textContent = price;
                    document.getElementById('completeModalAppDate').textContent = appDate;

                    const futureBox = document.getElementById('completeModalFutureWarn');
                    if (isFuture) {
                        document.getElementById('completeModalFutureDate').textContent = appDate;
                        futureBox.classList.remove('d-none');
                    } else {
                        futureBox.classList.add('d-none');
                    }
                    modal.show();
                });
            });
        })();

        function viewAppLogs(appId) {
            document.getElementById('logAppId').textContent = appId;
            const logContent = document.getElementById('logContent');
            logContent.innerHTML = '<div class="text-center py-3"><div class="spinner-border text-primary"></div></div>';
            new bootstrap.Modal(document.getElementById('auditLogModal')).show();

            fetch('index.php?action=get_logs&appointment_id=' + appId)
                .then(res => res.json())
                .then(logs => {
                    if (!logs || logs.length === 0) {
                        logContent.innerHTML = '<p class="text-muted text-center py-3 mb-0">Chưa có nhật ký nào cho đơn này.</p>';
                        return;
                    }
                    let html = '<ul class="list-group list-group-flush">';
                    logs.forEach(l => {
                        html += `
                            <li class="list-group-item px-0">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong class="text-primary">${l.action}</strong>
                                    <small class="text-muted">${l.created_at}</small>
                                </div>
                                <div class="small text-secondary mt-1">
                                    Thực hiện bởi: <strong>${l.performed_by || 'Hệ thống'}</strong>
                                    ${l.note ? ` - <em>"${l.note}"</em>` : ''}
                                </div>
                            </li>
                        `;
                    });
                    html += '</ul>';
                    logContent.innerHTML = html;
                })
                .catch(err => {
                    logContent.innerHTML = '<p class="text-danger text-center py-3 mb-0">Lỗi khi tải nhật ký: ' + err + '</p>';
                });
        }
    </script>
</body>
</html>
