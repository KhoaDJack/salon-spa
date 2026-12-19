<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/booking_conflict.php';

$message = '';
$message_type = 'success';

// =========================================================================
// AJAX TRA CỨU NHẬT KÝ ĐƠN HÀNG (AUDIT LOG - F3.7)
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_logs') {
    header('Content-Type: application/json; charset=utf-8');
    $app_id = (int)($_GET['appointment_id'] ?? 0);
    try {
        $stmt = $pdo->prepare("SELECT * FROM appointment_logs WHERE appointment_id = :id ORDER BY id ASC");
        $stmt->execute([':id' => $app_id]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// XỬ LÝ CÁC THAO TÁC POST (M2 & M3: DUYỆT, WALK-IN, ĐỔI THỢ, XÓA)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. CẬP NHẬT TRẠNG THÁI LỊCH HẸN (DÙNG STORED PROCEDURE CHUẨN .SKILL)
    if ($action === 'update_status') {
        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $new_status     = trim($_POST['new_status'] ?? '');
        $note           = trim($_POST['note'] ?? 'Cập nhật trạng thái bởi Admin');
        $valid_statuses = ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'];

        if ($appointment_id > 0 && in_array($new_status, $valid_statuses, true)) {
            try {
                // Gọi Stored Procedure đã tạo trong MariaDB
                $sp_stmt = $pdo->prepare("CALL sp_update_appointment_status(:id, :status, :by, :note)");
                $sp_stmt->execute([
                    ':id'     => $appointment_id,
                    ':status' => $new_status,
                    ':by'     => $_SESSION['full_name'] ?? 'Admin',
                    ':note'   => $note
                ]);
                $message = "Đã cập nhật trạng thái đơn #$appointment_id sang [" . strtoupper($new_status) . "] thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                // Fallback nếu SP có vấn đề
                $stmt = $pdo->prepare("UPDATE appointments SET status = :status WHERE id = :id");
                $stmt->execute([':status' => $new_status, ':id' => $appointment_id]);
                $message = "Đã cập nhật trạng thái đơn #$appointment_id!";
            }
        }
    }

    // 2. TẠO LỊCH HẸN WALK-IN TẠI QUẦY (F2.6)
    elseif ($action === 'create_walkin') {
        $customer_name    = trim($_POST['customer_name'] ?? '');
        $customer_phone   = trim($_POST['customer_phone'] ?? '');
        $customer_email   = trim($_POST['customer_email'] ?? '');
        $appointment_date = trim($_POST['appointment_date'] ?? date('Y-m-d'));
        $appointment_time = trim($_POST['appointment_time'] ?? date('H:i'));
        $staff_id         = (int)($_POST['staff_id'] ?? 0);
        $service_ids      = isset($_POST['service_ids']) && is_array($_POST['service_ids']) ? array_map('intval', $_POST['service_ids']) : [];
        $status           = trim($_POST['status'] ?? 'confirmed');
        $note             = trim($_POST['note'] ?? 'Khách vãng lai đến quầy');

        if (empty($customer_name) || empty($customer_phone) || empty($service_ids)) {
            $message = 'Vui lòng nhập Tên khách, Số điện thoại và chọn ít nhất 1 Dịch vụ.';
            $message_type = 'danger';
        } else {
            try {
                $pdo->beginTransaction();

                // Lấy thông tin giá và thời lượng dịch vụ
                $placeholders = str_repeat('?,', count($service_ids) - 1) . '?';
                $srv_stmt = $pdo->prepare("SELECT id, price, duration FROM services WHERE id IN ($placeholders)");
                $srv_stmt->execute($service_ids);
                $selected_services = $srv_stmt->fetchAll();

                $total_price = 0;
                $total_duration = 0;
                foreach ($selected_services as $s) {
                    $total_price += (float)$s['price'];
                    $total_duration += (int)$s['duration'];
                }

                $primary_service_id = $selected_services[0]['id'];

                // Kiểm tra chống trùng khoảng giờ + khóa dòng nếu lễ tân chỉ định thợ cụ thể (#8, #11)
                if ($staff_id > 0) {
                    $walkin_slot = lock_and_validate_booking_slot(
                        $pdo,
                        $staff_id,
                        $appointment_date,
                        $appointment_time,
                        $total_duration
                    );
                    if (!$walkin_slot['ok']) {
                        $pdo->rollBack();
                        $message = $walkin_slot['message'];
                        $message_type = 'danger';
                        goto walkin_done;
                    }
                    $staff_id = (int)$walkin_slot['staff_id'];
                }

                // Gắn user_id nếu khách đã có tài khoản thành viên khớp SĐT
                $walkin_user_id = null;
                $u_lookup = $pdo->prepare("SELECT id FROM users WHERE phone = :phone AND role = 'customer' LIMIT 1");
                $u_lookup->execute([':phone' => $customer_phone]);
                $matched_uid = $u_lookup->fetchColumn();
                if ($matched_uid) {
                    $walkin_user_id = (int)$matched_uid;
                }

                // Tạo đơn trong `appointments` với is_walkin = 1
                $insert_sql = "INSERT INTO appointments 
                    (user_id, customer_name, customer_phone, customer_email, service_id, total_price, total_duration, staff_id, appointment_date, appointment_time, status, note, is_walkin) 
                    VALUES 
                    (:user_id, :name, :phone, :email, :service_id, :total_price, :total_duration, :staff_id, :app_date, :app_time, :status, :note, 1)";
                $stmt = $pdo->prepare($insert_sql);
                $stmt->execute([
                    ':user_id'        => $walkin_user_id,
                    ':name'           => $customer_name,
                    ':phone'          => $customer_phone,
                    ':email'          => !empty($customer_email) ? $customer_email : null,
                    ':service_id'     => $primary_service_id,
                    ':total_price'    => $total_price,
                    ':total_duration' => $total_duration,
                    ':staff_id'       => $staff_id > 0 ? $staff_id : null,
                    ':app_date'       => $appointment_date,
                    ':app_time'       => normalize_booking_time($appointment_time),
                    ':status'         => $status,
                    ':note'           => $note
                ]);
                $new_id = $pdo->lastInsertId();

                // Chèn bảng chi tiết `appointment_services`
                $item_stmt = $pdo->prepare("INSERT INTO appointment_services (appointment_id, service_id, price, duration) VALUES (:app_id, :srv_id, :price, :dur)");
                foreach ($selected_services as $s) {
                    $item_stmt->execute([
                        ':app_id' => $new_id,
                        ':srv_id' => $s['id'],
                        ':price'  => $s['price'],
                        ':dur'    => $s['duration']
                    ]);
                }

                // Ghi log
                $log_stmt = $pdo->prepare("INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) VALUES (:id, 'Tạo đơn Walk-in tại quầy', NULL, :status, :by, 'Lễ tân tiếp nhận trực tiếp')");
                $log_stmt->execute([
                    ':id'     => $new_id,
                    ':status' => $status,
                    ':by'     => $_SESSION['full_name'] ?? 'Admin'
                ]);

                $pdo->commit();
                $message = "Đã tạo thành công đơn Walk-in #$new_id cho khách $customer_name!";
                walkin_done:
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $message = "Lỗi khi tạo đơn Walk-in: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 3. ĐIỀU CHỈNH LỊCH / ĐỔI THỢ / DỜI GIỜ (F2.8, F3.6)
    elseif ($action === 'reassign_appointment') {
        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $new_staff_id   = (int)($_POST['new_staff_id'] ?? 0);
        $new_date       = trim($_POST['new_date'] ?? '');
        $new_time       = trim($_POST['new_time'] ?? '');
        $note           = trim($_POST['note'] ?? 'Điều chỉnh lịch hẹn');

        if ($appointment_id > 0 && !empty($new_date) && !empty($new_time)) {
            try {
                $pdo->beginTransaction();

                // Khóa đơn đang điều chỉnh để lấy thời lượng chuẩn xác
                $cur_app_stmt = $pdo->prepare("SELECT COALESCE(NULLIF(total_duration, 0), 30) AS dur FROM appointments WHERE id = :id FOR UPDATE");
                $cur_app_stmt->execute([':id' => $appointment_id]);
                $cur_dur = (int)($cur_app_stmt->fetchColumn() ?: 30);

                // Nếu gán thợ cụ thể, kiểm tra giao thoa khoảng giờ & khóa dòng thợ (#8, #11)
                if ($new_staff_id > 0) {
                    $reassign_slot = lock_and_validate_booking_slot(
                        $pdo,
                        $new_staff_id,
                        $new_date,
                        $new_time,
                        $cur_dur,
                        $appointment_id
                    );
                    if (!$reassign_slot['ok']) {
                        $pdo->rollBack();
                        $message = $reassign_slot['message'];
                        $message_type = 'danger';
                        goto reassign_done;
                    }
                    $new_staff_id = (int)$reassign_slot['staff_id'];
                }

                $stmt = $pdo->prepare("UPDATE appointments SET staff_id = :staff_id, appointment_date = :app_date, appointment_time = :app_time WHERE id = :id");
                $stmt->execute([
                    ':staff_id' => $new_staff_id > 0 ? $new_staff_id : null,
                    ':app_date' => $new_date,
                    ':app_time' => normalize_booking_time($new_time),
                    ':id'       => $appointment_id
                ]);

                // Ghi vết log
                $log_stmt = $pdo->prepare("INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) VALUES (:id, 'Điều chỉnh lịch/Đổi thợ', NULL, NULL, :by, :note)");
                $log_stmt->execute([
                    ':id'   => $appointment_id,
                    ':by'   => $_SESSION['full_name'] ?? 'Admin',
                    ':note' => "Dời sang ngày $new_date lúc $new_time. Ghi chú: $note"
                ]);

                $pdo->commit();
                $message = "Đã điều chỉnh lịch hẹn #$appointment_id thành công!";
                reassign_done:
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $message = "Lỗi khi điều chỉnh lịch: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 4. XÓA LỊCH HẸN
    elseif ($action === 'delete') {
        $delete_id = (int)($_POST['delete_id'] ?? 0);
        if ($delete_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM appointments WHERE id = :id");
                $stmt->execute([':id' => $delete_id]);
                $message = "Đã xóa lịch hẹn #$delete_id.";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi xóa lịch hẹn.";
                $message_type = 'danger';
            }
        }
    }

    // 5. QUÉT & DỌN DẸP TOÀN BỘ ĐƠN QUÁ HẠN CHƯA DUYỆT (M3 - AUTO EXPIRE)
    elseif ($action === 'cleanup_expired') {
        try {
            $expired_stmt = $pdo->prepare("
                SELECT id, appointment_date, appointment_time, customer_name 
                FROM appointments 
                WHERE status = 'pending' 
                  AND STR_TO_DATE(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i') < NOW()
            ");
            $expired_stmt->execute();
            $expired_list = $expired_stmt->fetchAll();
            $count_cleaned = count($expired_list);

            if ($count_cleaned > 0) {
                $cancel_stmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = :id");
                $log_exp_stmt = $pdo->prepare("
                    INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) 
                    VALUES (:id, 'Hệ thống tự động hủy đơn quá hạn', 'pending', 'cancelled', :by, :note)
                ");

                foreach ($expired_list as $el) {
                    $cancel_stmt->execute([':id' => $el['id']]);
                    $time_str = date('d/m/Y', strtotime($el['appointment_date'])) . ' lúc ' . substr($el['appointment_time'], 0, 5);
                    $log_exp_stmt->execute([
                        ':id'   => $el['id'],
                        ':by'   => $_SESSION['full_name'] ?? 'Admin',
                        ':note' => "Lịch hẹn vào $time_str đã quá hạn mà chưa được duyệt xác nhận (Hết hạn duyệt)."
                    ]);
                }
                $message = "Đã quét và tự động chuyển $count_cleaned đơn quá hạn sang trạng thái [Đã hủy] thành công!";
            } else {
                $message = "Hiện không có đơn chờ duyệt nào bị quá hạn.";
                $message_type = 'info';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $message = "Lỗi khi quét đơn quá hạn: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// =========================================================================
// TỰ ĐỘNG XỬ LÝ ĐƠN QUÁ HẠN NGAY KHI TẢI TRANG (AUTO-EXPIRE BACKGROUND - M3)
// =========================================================================
try {
    $auto_exp_stmt = $pdo->prepare("
        SELECT id, appointment_date, appointment_time 
        FROM appointments 
        WHERE status = 'pending' 
          AND STR_TO_DATE(CONCAT(appointment_date, ' ', appointment_time), '%Y-%m-%d %H:%i') < NOW()
    ");
    $auto_exp_stmt->execute();
    $auto_expired = $auto_exp_stmt->fetchAll();

    if (!empty($auto_expired)) {
        $cancel_stmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = :id");
        $log_exp_stmt = $pdo->prepare("
            INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) 
            VALUES (:id, 'Hệ thống tự động hủy đơn quá hạn', 'pending', 'cancelled', 'Hệ thống tự động', :note)
        ");
        foreach ($auto_expired as $ae) {
            $cancel_stmt->execute([':id' => $ae['id']]);
            $time_str = date('d/m/Y', strtotime($ae['appointment_date'])) . ' lúc ' . substr($ae['appointment_time'], 0, 5);
            $log_exp_stmt->execute([
                ':id'   => $ae['id'],
                ':note' => "Lịch hẹn vào $time_str đã trôi qua thời gian hẹn mà chưa được duyệt (Expired)."
            ]);
        }
    }
} catch (PDOException $e) {
    error_log("Lỗi auto-expire: " . $e->getMessage());
}

// =========================================================================
// THỐNG KÊ NHANH DASHBOARD DÙNG STORED PROCEDURE (M7 & .SKILL)
// =========================================================================
try {
    $sp_stats = $pdo->query("CALL sp_get_dashboard_stats()")->fetch();
    $stat_total       = (int)($sp_stats['total_appointments'] ?? 0);
    $stat_pending     = (int)($sp_stats['pending_appointments'] ?? 0);
    $stat_confirmed   = (int)($sp_stats['confirmed_appointments'] ?? 0);
    $stat_in_progress = (int)($sp_stats['in_progress_appointments'] ?? 0);
    $stat_completed   = (int)($sp_stats['completed_appointments'] ?? 0);
    $stat_cancelled   = (int)($sp_stats['cancelled_appointments'] ?? 0);
    $stat_revenue     = (float)($sp_stats['total_revenue'] ?? 0);
    
    // Đóng cursor để chạy được câu query tiếp theo sau khi gọi SP trong PDO MySQL
    $pdo->query("SELECT 1")->closeCursor();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $stat_total = $stat_pending = $stat_confirmed = $stat_in_progress = $stat_completed = $stat_cancelled = $stat_revenue = 0;
}

// Lấy danh sách thợ và dịch vụ cho form Walk-in & Đổi thợ
try {
    $active_staff = $pdo->query("SELECT id, full_name, position FROM staff WHERE status = 1 ORDER BY id ASC")->fetchAll();
    $active_services = $pdo->query("SELECT id, name, price, duration FROM services WHERE status = 1 ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $active_staff = $active_services = [];
}

// =========================================================================
// QUY CHUẨN .SKILL: TÌM KIẾM, LỌC, SẮP XẾP & PHÂN TRANG CHO LỊCH HẸN
// =========================================================================
$search_q       = trim($_GET['q'] ?? '');
$filter_status  = trim($_GET['status'] ?? 'all');
$filter_source  = trim($_GET['source'] ?? 'all'); // all, web, walkin
$filter_date    = trim($_GET['date'] ?? '');
$sort_by        = trim($_GET['sort'] ?? 'date_desc');
$per_page_param = trim($_GET['limit'] ?? '10');
$page           = max(1, (int)($_GET['page'] ?? 1));

// Xây dựng điều kiện WHERE
$where_clauses = ["1=1"];
$params = [];

if (!empty($search_q)) {
    $where_clauses[] = "(a.customer_name LIKE :q OR a.customer_phone LIKE :q OR a.id = :qid)";
    $params[':q'] = '%' . $search_q . '%';
    $params[':qid'] = (int)preg_replace('/[^0-9]/', '', $search_q);
}

if ($filter_status !== 'all' && in_array($filter_status, ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'], true)) {
    $where_clauses[] = "a.status = :status";
    $params[':status'] = $filter_status;
}

if ($filter_source === 'walkin') {
    $where_clauses[] = "a.is_walkin = 1";
} elseif ($filter_source === 'web') {
    $where_clauses[] = "a.is_walkin = 0";
}

if (!empty($filter_date)) {
    $where_clauses[] = "a.appointment_date = :f_date";
    $params[':f_date'] = $filter_date;
}

$where_sql = implode(' AND ', $where_clauses);

// Sắp xếp
$order_sql = match ($sort_by) {
    'date_asc'   => 'a.appointment_date ASC, a.appointment_time ASC',
    'price_desc' => 'a.total_price DESC',
    'id_desc'    => 'a.id DESC',
    default      => 'a.appointment_date DESC, a.appointment_time DESC'
};

// Đếm tổng số bản ghi
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE $where_sql");
    $count_stmt->execute($params);
    $total_records = (int)$count_stmt->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $total_records = 0;
}

// Phân trang
$limit = 10;
$total_pages = 1;
$offset = 0;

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

// Lấy danh sách lịch hẹn trang hiện tại
try {
    $sql_appointments = "SELECT a.*, s.name AS service_name, st.full_name AS staff_name,
                                (SELECT GROUP_CONCAT(srv.name SEPARATOR ', ') 
                                 FROM appointment_services aps 
                                 JOIN services srv ON aps.service_id = srv.id 
                                 WHERE aps.appointment_id = a.id) AS all_services_names
                         FROM appointments a 
                         LEFT JOIN services s ON a.service_id = s.id 
                         LEFT JOIN staff st ON a.staff_id = st.id 
                         WHERE $where_sql 
                         ORDER BY $order_sql 
                         LIMIT $limit OFFSET $offset";
    $stmt_app = $pdo->prepare($sql_appointments);
    $stmt_app->execute($params);
    $appointments = $stmt_app->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $appointments = [];
}

// Hàm hỗ trợ build URL filter
function buildFilterUrl($newParams = []) {
    $params = $_GET;
    foreach ($newParams as $k => $v) {
        if ($v === null) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return 'index.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Lịch hẹn - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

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
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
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

    <!-- NAVBAR ADMIN -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="index.php">
                💈 <?= htmlspecialchars($cfg_salon_name) ?> <span class="badge bg-primary ms-1">Admin</span>
            </a>

            <!-- Menu chuyển trang quản trị -->
            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white fw-semibold active" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Quản lý Lịch hẹn
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Quản lý Dịch vụ
                </a>
                <a class="nav-link text-white-50" href="staff.php">
                    <i class="bi bi-people me-1"></i> Nhân sự & Ca trực
                </a>
                <a class="nav-link text-white-50" href="customers.php">
                    <i class="bi bi-person-lines-fill me-1 text-info"></i> Khách hàng & CRM
                </a>
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh giá
                </a>
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Thống kê
                </a>
                <a class="nav-link text-white-50" href="users.php">
                    <i class="bi bi-shield-check me-1 text-success"></i> Tài khoản & RBAC
                </a>
                <a class="nav-link text-white-50" href="settings.php">
                    <i class="bi bi-gear-fill me-1 text-warning"></i> Cấu hình
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <!-- Chuông thông báo thời gian thực (M6 - F6.5) -->
                <button type="button" class="btn btn-outline-light btn-sm position-relative" id="testChimeBtn" title="Thông báo thời gian thực & Bấm để thử chuông">
                    <i class="bi bi-bell-fill text-warning"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navbarNotifBadge" style="display:none;">0</span>
                </button>

                <span class="text-light small">
                    Xin chào, <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong> 
                    <span class="badge bg-secondary"><?= strtoupper($_SESSION['role']) ?></span>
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

        <!-- THÔNG BÁO NẾU CÓ -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TIÊU ĐỀ + NÚT TẠO WALK-IN (F2.6) & NÚT DỌN ĐƠN QUÁ HẠN -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold mb-1">Quản lý & Tiến độ Lịch hẹn</h3>
                <p class="text-muted mb-0">Theo dõi, duyệt lịch, tạo đơn tại quầy (Walk-in), điều phối thợ và cập nhật trạng thái</p>
            </div>
            <div class="d-flex gap-2">
                <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Bạn có muốn quét và tự động chuyển toàn bộ các đơn quá hạn chưa duyệt sang trạng thái Đã hủy?');">
                    <input type="hidden" name="action" value="cleanup_expired">
                    <button type="submit" class="btn btn-outline-warning shadow-sm" title="Quét & Chuyển các đơn chờ duyệt quá hạn sang Đã hủy">
                        <i class="bi bi-clock-history me-1"></i> Quét Đơn Quá Hạn
                    </button>
                </form>
                <button type="button" class="btn btn-success shadow-sm" data-bs-toggle="modal" data-bs-target="#walkinModal">
                    <i class="bi bi-person-walking me-1"></i> Tạo Lịch Walk-in (Tại Quầy)
                </button>
            </div>
        </div>

        <!-- THẺ THỐNG KÊ NHANH (M7) -->
        <div class="row g-3 mb-4">
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <small class="text-muted d-block mb-1">TỔNG LỊCH ĐẶT</small>
                    <h3 class="fw-bold text-dark mb-0"><?= $stat_total ?></h3>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-warning border-4">
                    <small class="text-muted d-block mb-1">CHỜ DUYỆT</small>
                    <h3 class="fw-bold text-warning mb-0"><?= $stat_pending ?></h3>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-primary border-4">
                    <small class="text-muted d-block mb-1">ĐÃ XÁC NHẬN</small>
                    <h3 class="fw-bold text-primary mb-0"><?= $stat_confirmed ?></h3>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-info border-4">
                    <small class="text-muted d-block mb-1">ĐANG THỰC HIỆN</small>
                    <h3 class="fw-bold text-info mb-0"><?= $stat_in_progress ?></h3>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-success border-4">
                    <small class="text-muted d-block mb-1">HOÀN TẤT</small>
                    <h3 class="fw-bold text-success mb-0"><?= $stat_completed ?></h3>
                </div>
            </div>
            <div class="col-md-2 col-6">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-success border-4">
                    <small class="text-muted d-block mb-1">DOANH THU THỰC TẾ</small>
                    <h4 class="fw-bold text-success mb-0"><?= number_format($stat_revenue, 0, ',', '.') ?> đ</h4>
                </div>
            </div>
        </div>

        <!-- THANH CÔNG CỤ TÌM KIẾM, LỌC, SẮP XẾP (.SKILL) -->
        <div class="card bg-white border-0 shadow-sm p-3 mb-3 rounded-3">
            <form method="GET" action="index.php" class="row g-2 align-items-center">

                <!-- Tìm kiếm -->
                <div class="col-md-3">
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" name="q" placeholder="Tìm tên, SĐT, #mã đơn..." value="<?= htmlspecialchars($search_q) ?>">
                    </div>
                </div>

                <!-- Lọc trạng thái -->
                <div class="col-md-2">
                    <select class="form-select" name="status" onchange="this.form.submit()">
                        <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>-- Trạng thái --</option>
                        <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>Chờ duyệt</option>
                        <option value="confirmed" <?= $filter_status === 'confirmed' ? 'selected' : '' ?>>Đã xác nhận</option>
                        <option value="in_progress" <?= $filter_status === 'in_progress' ? 'selected' : '' ?>>Đang thực hiện</option>
                        <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>Đã hoàn tất</option>
                        <option value="cancelled" <?= $filter_status === 'cancelled' ? 'selected' : '' ?>>Đã hủy</option>
                    </select>
                </div>

                <!-- Lọc nguồn đặt -->
                <div class="col-md-2">
                    <select class="form-select" name="source" onchange="this.form.submit()">
                        <option value="all" <?= $filter_source === 'all' ? 'selected' : '' ?>>-- Nguồn đặt --</option>
                        <option value="web" <?= $filter_source === 'web' ? 'selected' : '' ?>>🌐 Khách Web</option>
                        <option value="walkin" <?= $filter_source === 'walkin' ? 'selected' : '' ?>>🚶 Walk-in (Tại quầy)</option>
                    </select>
                </div>

                <!-- Lọc ngày -->
                <div class="col-md-2">
                    <input type="date" class="form-control" name="date" value="<?= htmlspecialchars($filter_date) ?>" onchange="this.form.submit()" title="Lọc theo ngày hẹn">
                </div>

                <!-- Số dòng / trang (.skill: 10, 20, 50, all) -->
                <div class="col-md-3 d-flex gap-2">
                    <select class="form-select" name="limit" onchange="this.form.submit()" title="Số lượng mỗi trang">
                        <option value="10" <?= $per_page_param === '10' ? 'selected' : '' ?>>10 / trang</option>
                        <option value="20" <?= $per_page_param === '20' ? 'selected' : '' ?>>20 / trang</option>
                        <option value="50" <?= $per_page_param === '50' ? 'selected' : '' ?>>50 / trang</option>
                        <option value="all" <?= $per_page_param === 'all' ? 'selected' : '' ?>>Tất cả</option>
                    </select>
                    <button type="submit" class="btn btn-primary" title="Lọc"><i class="bi bi-funnel-fill"></i></button>
                    <?php if (!empty($search_q) || $filter_status !== 'all' || $filter_source !== 'all' || !empty($filter_date)): ?>
                        <a href="index.php" class="btn btn-outline-danger" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>

            </form>
        </div>

        <!-- BẢNG DANH SÁCH LỊCH HẸN -->
        <div class="card table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4" style="width: 70px;">Mã</th>
                            <th>Khách hàng</th>
                            <th>Dịch vụ thực hiện</th>
                            <th>Tổng thanh toán</th>
                            <th>Thời gian hẹn</th>
                            <th>Chuyên viên</th>
                            <th>Nguồn</th>
                            <th>Trạng thái</th>
                            <th class="text-end pe-4" style="width: 200px;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($appointments)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-calendar-x display-5 d-block mb-2 text-secondary"></i>
                                    Không tìm thấy lịch hẹn nào phù hợp với bộ lọc hiện tại.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($appointments as $app): ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-muted">#<?= $app['id'] ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($app['customer_name']) ?></div>
                                        <a href="tel:<?= htmlspecialchars($app['customer_phone']) ?>" class="small text-decoration-none text-muted">
                                            <i class="bi bi-telephone text-primary me-1"></i><?= htmlspecialchars($app['customer_phone']) ?>
                                        </a>
                                        <?php if (!empty($app['note'])): ?>
                                            <div class="small text-muted fst-italic mt-1" title="<?= htmlspecialchars($app['note']) ?>">
                                                <i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars($app['note']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">
                                            <?= htmlspecialchars(!empty($app['all_services_names']) ? $app['all_services_names'] : ($app['service_name'] ?? 'Chưa xác định')) ?>
                                        </div>
                                        <?php if ((int)$app['total_duration'] > 0): ?>
                                            <small class="text-muted"><i class="bi bi-clock me-1"></i><?= (int)$app['total_duration'] ?> phút</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="text-primary fw-bold">
                                            <?= number_format((float)($app['total_price'] > 0 ? $app['total_price'] : ($app['service_price'] ?? 0)), 0, ',', '.') ?> đ
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <?= date('d/m/Y', strtotime($app['appointment_date'])) ?>
                                        </div>
                                        <span class="badge bg-light text-dark border">
                                            <i class="bi bi-clock me-1"></i><?= substr($app['appointment_time'], 0, 5) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($app['staff_name'])): ?>
                                            <span class="badge bg-light text-primary border border-primary-subtle">
                                                <i class="bi bi-person me-1"></i><?= htmlspecialchars($app['staff_name']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border">Chưa gán thợ</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($app['is_walkin'])): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">
                                                <i class="bi bi-person-walking me-1"></i>Tại quầy
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                <i class="bi bi-globe me-1"></i>Web
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $app_dt_ts = strtotime($app['appointment_date'] . ' ' . $app['appointment_time']);
                                        $is_past = ($app_dt_ts < time());

                                        if ($app['status'] === 'pending' && $is_past) {
                                            $badge_class = 'bg-danger-subtle text-danger border border-danger-subtle';
                                            $status_name = 'Đã quá hạn';
                                        } else {
                                            $badge_class = match ($app['status']) {
                                                'confirmed'   => 'badge-confirmed',
                                                'in_progress' => 'badge-in_progress',
                                                'completed'   => 'badge-completed',
                                                'cancelled'   => 'badge-cancelled',
                                                default       => 'badge-pending'
                                            };
                                            $status_name = match ($app['status']) {
                                                'confirmed'   => 'Đã duyệt',
                                                'in_progress' => 'Đang làm',
                                                'completed'   => 'Hoàn tất',
                                                'cancelled'   => 'Đã hủy',
                                                default       => 'Chờ duyệt'
                                            };
                                        }
                                        ?>
                                        <span class="badge <?= $badge_class ?> px-2 py-1"><?= $status_name ?></span>
                                    </td>
                                    <td class="text-end pe-4">
                                        <div class="btn-group btn-group-sm">

                                            <!-- Nút chuyển trạng thái nhanh -->
                                            <?php if ($app['status'] === 'pending'): ?>
                                                <?php if (!$is_past): ?>
                                                    <form method="POST" action="index.php" class="d-inline">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="appointment_id" value="<?= $app['id'] ?>">
                                                        <input type="hidden" name="new_status" value="confirmed">
                                                        <button type="submit" class="btn btn-outline-primary" title="Duyệt lịch">
                                                            <i class="bi bi-check-lg"></i> Duyệt
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-danger border border-danger-subtle py-2 px-2" title="Lịch hẹn đã quá thời gian hẹn. Bấm icon Lịch bên cạnh để dời sang ngày mới nếu khách muốn hẹn lại!">
                                                        <i class="bi bi-exclamation-circle me-1"></i> Quá hạn
                                                    </span>
                                                <?php endif; ?>
                                            <?php elseif ($app['status'] === 'confirmed'): ?>
                                                <form method="POST" action="index.php" class="d-inline">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="appointment_id" value="<?= $app['id'] ?>">
                                                    <input type="hidden" name="new_status" value="in_progress">
                                                    <button type="submit" class="btn btn-outline-info" title="Khách bắt đầu làm">
                                                        <i class="bi bi-play-fill"></i> Bắt đầu
                                                    </button>
                                                </form>
                                            <?php elseif ($app['status'] === 'in_progress'): ?>
                                                <form method="POST" action="index.php" class="d-inline">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="appointment_id" value="<?= $app['id'] ?>">
                                                    <input type="hidden" name="new_status" value="completed">
                                                    <button type="submit" class="btn btn-outline-success" title="Hoàn tất dịch vụ">
                                                        <i class="bi bi-check2-all"></i> Xong
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- Nút Đổi thợ / Dời giờ (F2.8, F3.6) -->
                                            <button 
                                                type="button" 
                                                class="btn btn-outline-secondary reassign-btn"
                                                data-id="<?= $app['id'] ?>"
                                                data-name="<?= htmlspecialchars($app['customer_name']) ?>"
                                                data-staff="<?= $app['staff_id'] ?>"
                                                data-date="<?= $app['appointment_date'] ?>"
                                                data-time="<?= $app['appointment_time'] ?>"
                                                title="Đổi thợ hoặc dời ngày giờ"
                                            >
                                                <i class="bi bi-calendar-range"></i>
                                            </button>

                                            <!-- Nút Nhật ký đơn hàng (Audit Log - F3.7) -->
                                            <button 
                                                type="button" 
                                                class="btn btn-outline-info view-log-btn"
                                                data-id="<?= $app['id'] ?>"
                                                title="Xem nhật ký thao tác (Audit Log)"
                                            >
                                                <i class="bi bi-clock-history"></i>
                                            </button>

                                            <!-- Nút Hủy / Xóa -->
                                            <?php if ($app['status'] !== 'cancelled' && $app['status'] !== 'completed'): ?>
                                                <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn hủy đơn này?');">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="appointment_id" value="<?= $app['id'] ?>">
                                                    <input type="hidden" name="new_status" value="cancelled">
                                                    <button type="submit" class="btn btn-outline-warning" title="Hủy đơn">
                                                        <i class="bi bi-x-circle"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Xóa vĩnh viễn đơn này?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="delete_id" value="<?= $app['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger" title="Xóa">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- THANH PHÂN TRANG CHUẨN .SKILL -->
            <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="text-muted small">
                        Hiển thị từ <strong><?= $offset + 1 ?></strong> đến <strong><?= min($offset + $limit, $total_records) ?></strong> trên tổng số <strong><?= $total_records ?></strong> lịch hẹn
                    </span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= buildFilterUrl(['page' => $page - 1]) ?>">Trước</a>
                            </li>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= buildFilterUrl(['page' => $i]) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= buildFilterUrl(['page' => $page + 1]) ?>">Sau</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>

        </div>

    </div>

    <!-- ==========================================
         MODAL TẠO LỊCH WALK-IN TẠI QUẦY (F2.6)
    =========================================== -->
    <div class="modal fade" id="walkinModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-walking me-1"></i> Tiếp Nhận Khách Hàng Tại Quầy (Walk-in)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="index.php">
                    <input type="hidden" name="action" value="create_walkin">
                    <div class="modal-body p-4">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Tên khách hàng <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="customer_name" placeholder="Nguyễn Văn A" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Số điện thoại <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control" name="customer_phone" placeholder="0901234567" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Email (nếu có)</label>
                                <input type="email" class="form-control" name="customer_email" placeholder="khach@example.com">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Trạng thái tiếp nhận ban đầu</label>
                                <select class="form-select" name="status">
                                    <option value="in_progress">⚡ Khách đang làm luôn (In-Progress)</option>
                                    <option value="confirmed" selected>✅ Đã xác nhận (Confirmed)</option>
                                </select>
                            </div>

                            <!-- Chọn nhiều dịch vụ -->
                            <div class="col-md-12">
                                <label class="form-label fw-bold">Dịch vụ khách chọn làm <span class="text-danger">*</span></label>
                                <div class="p-3 bg-light rounded-3" style="max-height: 180px; overflow-y: auto;">
                                    <div class="row g-2">
                                        <?php foreach ($active_services as $as): ?>
                                            <div class="col-md-6">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="service_ids[]" value="<?= $as['id'] ?>" id="walkin_srv_<?= $as['id'] ?>">
                                                    <label class="form-check-label" for="walkin_srv_<?= $as['id'] ?>">
                                                        <?= htmlspecialchars($as['name']) ?> - <span class="text-primary fw-bold"><?= number_format($as['price'], 0, ',', '.') ?> đ</span>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-bold">Chuyên viên phụ trách</label>
                                <select class="form-select" name="staff_id">
                                    <option value="0">-- Chưa gán thợ --</option>
                                    <?php foreach ($active_staff as $ast): ?>
                                        <option value="<?= $ast['id'] ?>"><?= htmlspecialchars($ast['full_name']) ?> (<?= htmlspecialchars($ast['position']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-bold">Ngày thực hiện</label>
                                <input type="date" class="form-control" name="appointment_date" value="<?= date('Y-m-d') ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-bold">Giờ thực hiện</label>
                                <input type="time" class="form-control" name="appointment_time" value="<?= date('H:i') ?>" required>
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-bold">Ghi chú tại quầy</label>
                                <input type="text" class="form-control" name="note" placeholder="Ví dụ: Khách quen anh Minh, yêu cầu cắt nhanh...">
                            </div>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i> Tạo Đơn Walk-in</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL ĐIỀU CHỈNH LỊCH / ĐỔI THỢ (F2.8, F3.6)
    =========================================== -->
    <div class="modal fade" id="reassignModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-calendar-range me-1"></i> Điều Chỉnh Lịch / Đổi Thợ
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="index.php">
                    <input type="hidden" name="action" value="reassign_appointment">
                    <input type="hidden" name="appointment_id" id="reassignAppId">
                    <div class="modal-body p-4">

                        <p class="mb-3">Đang điều chỉnh lịch hẹn cho: <strong id="reassignCustName" class="text-primary"></strong></p>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Chuyên viên / Thợ mới</label>
                            <select class="form-select" name="new_staff_id" id="reassignStaffId">
                                <option value="0">-- Chưa gán thợ --</option>
                                <?php foreach ($active_staff as $ast): ?>
                                    <option value="<?= $ast['id'] ?>"><?= htmlspecialchars($ast['full_name']) ?> (<?= htmlspecialchars($ast['position']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Ngày hẹn mới</label>
                                <input type="date" class="form-control" name="new_date" id="reassignDate" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Giờ hẹn mới</label>
                                <input type="time" class="form-control" name="new_time" id="reassignTime" required>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-bold">Lý do điều chỉnh (Lưu vào Audit Log)</label>
                            <input type="text" class="form-control" name="note" placeholder="Ví dụ: Khách gọi xin dời giờ, thợ bận ca...">
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Lưu Thay Đổi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL XEM NHẬT KÝ ĐƠN HÀNG (AUDIT LOG - F3.7)
    =========================================== -->
    <div class="modal fade" id="auditLogModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-clock-history me-1 text-info"></i> Lịch Sử Nhật Ký Thao Tác (Audit Log) - Đơn #<span id="logAppointmentId"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4" id="logModalBody">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Chuông & Thông báo thời gian thực (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

    <!-- Script mở modal Điều chỉnh lịch hẹn & Xem nhật ký -->
    <script>
        document.querySelectorAll('.reassign-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('reassignAppId').value = this.dataset.id;
                document.getElementById('reassignCustName').textContent = this.dataset.name + ' (Đơn #' + this.dataset.id + ')';
                document.getElementById('reassignStaffId').value = this.dataset.staff || 0;
                document.getElementById('reassignDate').value = this.dataset.date;
                document.getElementById('reassignTime').value = this.dataset.time;

                const reassignModal = new bootstrap.Modal(document.getElementById('reassignModal'));
                reassignModal.show();
            });
        });

        // Xử lý xem Audit Log
        function escapeHtml(text) {
            if (!text) return '';
            return String(text).replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        }

        document.querySelectorAll('.view-log-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const appId = this.dataset.id;
                document.getElementById('logAppointmentId').textContent = appId;
                const logBody = document.getElementById('logModalBody');
                logBody.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><div class="mt-2 text-muted">Đang tải nhật ký đơn hàng...</div></div>';
                
                const logModal = new bootstrap.Modal(document.getElementById('auditLogModal'));
                logModal.show();

                fetch(`index.php?action=get_logs&appointment_id=${appId}`)
                    .then(res => res.json())
                    .then(logs => {
                        if (!logs || logs.length === 0) {
                            logBody.innerHTML = '<div class="alert alert-secondary text-center mb-0">Chưa có bản ghi nhật ký nào cho đơn này.</div>';
                            return;
                        }
                        let html = '<div class="list-group list-group-flush">';
                        logs.forEach(l => {
                            html += `
                                <div class="list-group-item p-3 border rounded mb-2 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h6 class="fw-bold text-primary mb-0"><i class="bi bi-clock-history me-1"></i>${escapeHtml(l.action)}</h6>
                                        <small class="text-muted"><i class="bi bi-calendar-event me-1"></i>${escapeHtml(l.created_at)}</small>
                                    </div>
                                    <div class="small text-muted mb-1">
                                        Người thực hiện: <span class="badge bg-secondary">${escapeHtml(l.performed_by || 'Hệ thống')}</span>
                                        ${l.old_status ? `<span class="ms-2">Trạng thái: <code>${escapeHtml(l.old_status)}</code> ➔ <code class="text-success">${escapeHtml(l.new_status)}</code></span>` : ''}
                                    </div>
                                    ${l.note ? `<div class="small bg-white p-2 rounded border border-start border-3 border-info mt-1"><em>${escapeHtml(l.note)}</em></div>` : ''}
                                </div>
                            `;
                        });
                        html += '</div>';
                        logBody.innerHTML = html;
                    })
                    .catch(err => {
                        logBody.innerHTML = '<div class="alert alert-danger mb-0">Lỗi khi tải nhật ký: ' + escapeHtml(err.message) + '</div>';
                    });
            });
        });
    </script>

</body>

</html>
