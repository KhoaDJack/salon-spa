<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';
$active_tab = $_GET['tab'] ?? 'customers'; // 'customers' hoặc 'blacklist'

// =========================================================================
// XỬ LÝ CÁC THAO TÁC BLACKLIST & KHÁCH HÀNG (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. THÊM VÀO DANH SÁCH ĐEN (BLACKLIST - F5.5)
    if ($action === 'add_blacklist') {
        $phone         = trim($_POST['phone'] ?? '');
        $customer_name = trim($_POST['customer_name'] ?? '');
        $reason        = trim($_POST['reason'] ?? 'Đặt ảo / Không đến (No-show)');

        if (empty($phone)) {
            $message = 'Vui lòng nhập số điện thoại cần đưa vào danh sách đen.';
            $message_type = 'danger';
        } elseif (!preg_match('/^0[35789][0-9]{8}$/', $phone)) {
            $message = 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09 (VD: 0912345678).';
            $message_type = 'danger';
        } else {
            try {
                // 1. KIỂM TRA KHÁCH HÀNG ĐÃ TỒN TẠI TRONG CSDL SALON CHƯA (THEO HƯỚNG 1 CHUẨN CRM)
                // Kiểm tra trong lịch hẹn (appointments)
                $chk_app = $pdo->prepare("SELECT customer_name FROM appointments WHERE customer_phone = :p ORDER BY id DESC LIMIT 1");
                $chk_app->execute([':p' => $phone]);
                $app_customer = $chk_app->fetch(PDO::FETCH_ASSOC);

                // Kiểm tra trong tài khoản khách hàng (users)
                $chk_cust_user = $pdo->prepare("SELECT full_name FROM users WHERE phone = :p AND role = 'customer' LIMIT 1");
                $chk_cust_user->execute([':p' => $phone]);
                $user_customer = $chk_cust_user->fetch(PDO::FETCH_ASSOC);

                if (!$app_customer && !$user_customer) {
                    $message = "❌ KHÔNG TÌM THẤY: Số điện thoại \"$phone\" chưa từng có dữ liệu lịch hẹn hoặc tài khoản thành viên tại Salon. Bạn chỉ có thể đưa vào Blacklist những khách hàng đã có trong hệ thống CSDL!";
                    $message_type = 'danger';
                } else {
                    // Tự động lấy tên khách hàng nếu Admin để trống
                    if (empty($customer_name)) {
                        $customer_name = $app_customer['customer_name'] ?? ($user_customer['full_name'] ?? 'Khách hàng');
                    }

                    $stmt = $pdo->prepare("
                        INSERT INTO customer_blacklist (phone, customer_name, reason, created_by)
                        VALUES (:phone, :name, :reason, :by)
                        ON DUPLICATE KEY UPDATE reason = :reason_upd, customer_name = :name_upd
                    ");
                    $stmt->execute([
                        ':phone'      => $phone,
                        ':name'       => !empty($customer_name) ? $customer_name : null,
                        ':reason'     => !empty($reason) ? $reason : 'Đặt ảo / Bỏ hẹn',
                        ':by'         => $_SESSION['full_name'] ?? 'Admin',
                        ':reason_upd' => !empty($reason) ? $reason : 'Đặt ảo / Bỏ hẹn',
                        ':name_upd'   => !empty($customer_name) ? $customer_name : null
                    ]);

                    // Kiểm tra xem số này có trùng với nhân viên nào không để ghi chú thông tin thân thiện
                    $chk_staff = $pdo->prepare("SELECT full_name, position FROM staff WHERE phone = :phone LIMIT 1");
                    $chk_staff->execute([':phone' => $phone]);
                    $staff_info = $chk_staff->fetch(PDO::FETCH_ASSOC);

                    $staff_note = '';
                    if ($staff_info) {
                        $staff_note = " (Lưu ý: Số này trùng với thợ {$staff_info['full_name']}, hệ thống chỉ chặn đặt lịch làm khách, quyền làm việc của thợ vẫn bình thường).";
                    }

                    $message = "Đã đưa khách hàng \"$customer_name\" ($phone) vào Danh sách đen (Blacklist). Số điện thoại này sẽ bị chặn khi đặt lịch hẹn trực tuyến!$staff_note";
                    $message_type = 'success';
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi thêm Blacklist: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 2. GỠ KHỎI DANH SÁCH ĐEN (REMOVE FROM BLACKLIST - F5.5)
    elseif ($action === 'remove_blacklist') {
        $phone = trim($_POST['phone'] ?? '');
        if (!empty($phone)) {
            try {
                $stmt = $pdo->prepare("DELETE FROM customer_blacklist WHERE phone = :phone");
                $stmt->execute([':phone' => $phone]);
                $message = "Đã gỡ số điện thoại $phone khỏi Danh sách đen. Khách hàng có thể đặt lịch trở lại bình thường.";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi gỡ Blacklist: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// =========================================================================
// AJAX LẤY CHI TIẾT LỊCH SỬ ĐẶT LỊCH CỦA 1 KHÁCH HÀNG
// =========================================================================
if (isset($_GET['action']) && $_GET['action'] === 'get_customer_history') {
    header('Content-Type: application/json; charset=utf-8');
    $cust_phone = trim($_GET['phone'] ?? '');
    try {
        $stmt = $pdo->prepare("
            SELECT a.id, a.customer_name, a.appointment_date, a.appointment_time, a.status, a.total_price,
                   st.full_name AS staff_name,
                   COALESCE((SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                             FROM appointment_services aps 
                             JOIN services srv ON aps.service_id = srv.id 
                             WHERE aps.appointment_id = a.id), s.name, 'Dịch vụ') AS service_names
            FROM appointments a
            LEFT JOIN services s ON a.service_id = s.id
            LEFT JOIN staff st ON a.staff_id = st.id
            WHERE a.customer_phone = :phone
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
        ");
        $stmt->execute([':phone' => $cust_phone]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// THỐNG KÊ TỔNG QUAN CRM KHÁCH HÀNG
// =========================================================================
try {
    $stat_total_customers = (int)$pdo->query("SELECT COUNT(DISTINCT customer_phone) FROM appointments WHERE customer_phone IS NOT NULL AND customer_phone != ''")->fetchColumn();
    $stat_blacklist_count = (int)$pdo->query("SELECT COUNT(*) FROM customer_blacklist")->fetchColumn();
    
    // Khách VIP: Chi tiêu >= 1.000.000 đ
    $vip_sql = "
        SELECT COUNT(*) FROM (
            SELECT customer_phone, SUM(total_price) AS total_spent 
            FROM appointments 
            WHERE status = 'completed' AND customer_phone IS NOT NULL AND customer_phone != ''
            GROUP BY customer_phone 
            HAVING total_spent >= 1000000
        ) sub
    ";
    $stat_vip_count = (int)$pdo->query($vip_sql)->fetchColumn();

    // Tổng doanh thu từ toàn bộ khách hàng
    $stat_total_revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM appointments WHERE status = 'completed'")->fetchColumn();
} catch (PDOException $e) {
    $stat_total_customers = $stat_blacklist_count = $stat_vip_count = 0;
    $stat_total_revenue = 0;
}

// =========================================================================
// LẤY DỮ LIỆU TAB 1: CSDL KHÁCH HÀNG (CRM) CHUẨN .SKILL
// =========================================================================
$search_q       = trim($_GET['q'] ?? '');
$filter_type    = trim($_GET['type'] ?? 'all');     // all, vip, regular, new
$filter_status  = trim($_GET['status'] ?? 'all');   // all, normal, blacklisted
$sort_by        = trim($_GET['sort'] ?? 'spent_desc');
$per_page_param = trim($_GET['limit'] ?? '10');
$page           = max(1, (int)($_GET['page'] ?? 1));

// Điều kiện lọc HAVING / WHERE cho Khách hàng
$where_clauses = ["a.customer_phone IS NOT NULL AND a.customer_phone != ''"];
$params = [];

if (!empty($search_q)) {
    $where_clauses[] = "(a.customer_name LIKE :q OR a.customer_phone LIKE :q OR a.customer_email LIKE :q)";
    $params[':q'] = "%$search_q%";
}

$where_sql = implode(' AND ', $where_clauses);

// HAVING clauses
$having_clauses = [];
if ($filter_type === 'vip') {
    $having_clauses[] = "total_spent >= 1000000";
} elseif ($filter_type === 'regular') {
    $having_clauses[] = "total_spent < 1000000 AND completed_count >= 2";
} elseif ($filter_type === 'new') {
    $having_clauses[] = "completed_count <= 1";
}

if ($filter_status === 'blacklisted') {
    $having_clauses[] = "blacklist_id IS NOT NULL";
} elseif ($filter_status === 'normal') {
    $having_clauses[] = "blacklist_id IS NULL";
}

$having_sql = !empty($having_clauses) ? "HAVING " . implode(' AND ', $having_clauses) : "";

// Sắp xếp
$order_sql = match ($sort_by) {
    'spent_asc'      => 'ORDER BY total_spent ASC',
    'completed_desc' => 'ORDER BY completed_count DESC',
    'cancelled_desc' => 'ORDER BY cancelled_count DESC',
    'visit_desc'     => 'ORDER BY last_visit_date DESC',
    'name_asc'       => 'ORDER BY customer_name ASC',
    default          => 'ORDER BY total_spent DESC, completed_count DESC'
};

// Đếm tổng số khách
$count_crm_sql = "
    SELECT COUNT(*) FROM (
        SELECT 
            a.customer_phone,
            COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS total_spent,
            SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            b.id AS blacklist_id
        FROM appointments a
        LEFT JOIN customer_blacklist b ON a.customer_phone = b.phone
        WHERE $where_sql
        GROUP BY a.customer_phone
        $having_sql
    ) sub
";
$c_stmt = $pdo->prepare($count_crm_sql);
$c_stmt->execute($params);
$total_records = (int)$c_stmt->fetchColumn();

// Phân trang
if ($per_page_param === 'all') {
    $limit = $total_records > 0 ? $total_records : 1000;
    $offset = 0;
    $total_pages = 1;
} else {
    $limit = in_array((int)$per_page_param, [10, 20, 50], true) ? (int)$per_page_param : 10;
    $total_pages = max(1, (int)ceil($total_records / $limit));
    if ($page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $limit;
}

// Truy vấn danh sách CRM
$customers = [];
try {
    $crm_sql = "
        SELECT 
            a.customer_phone,
            MAX(a.customer_name) AS customer_name,
            MAX(a.customer_email) AS customer_email,
            COUNT(a.id) AS total_bookings,
            SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS total_spent,
            MAX(a.appointment_date) AS last_visit_date,
            b.id AS blacklist_id,
            b.reason AS blacklist_reason,
            b.created_at AS blacklisted_at
        FROM appointments a
        LEFT JOIN customer_blacklist b ON a.customer_phone = b.phone
        WHERE $where_sql
        GROUP BY a.customer_phone
        $having_sql
        $order_sql
        LIMIT $limit OFFSET $offset
    ";
    $stmt = $pdo->prepare($crm_sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $customers = [];
}

// LẤY DANH SÁCH BLACKLIST CHO TAB 2
$blacklist_items = [];
try {
    $bl_stmt = $pdo->query("SELECT * FROM customer_blacklist ORDER BY created_at DESC");
    $blacklist_items = $bl_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $blacklist_items = [];
}

function getInitials($fullName) {
    $words = preg_split('/\s+/u', trim($fullName));
    if (count($words) >= 2) {
        $first = mb_substr_custom($words[0], 0, 1);
        $last  = mb_substr_custom(end($words), 0, 1);
        return strtoupper($first . $last);
    }
    return 'KH';
}
function mb_substr_custom($str, $start, $len) {
    if (function_exists('mb_substr')) return mb_substr($str, $start, $len, 'UTF-8');
    return substr($str, $start, $len);
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Khách hàng & Blacklist - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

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
        .cust-avatar-sm {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d6efd, #0dcaf0);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            flex-shrink: 0;
        }
        .nav-tabs .nav-link {
            font-size: 1.05rem;
            font-weight: 600;
            color: #6c757d;
            border: none;
            padding: 12px 24px;
            border-bottom: 3px solid transparent;
        }
        .nav-tabs .nav-link.active {
            color: #0d6efd;
            border-bottom: 3px solid #0d6efd;
            background: transparent;
        }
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

            <!-- Menu quản trị -->
            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white-50" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Quản lý Lịch hẹn
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Quản lý Dịch vụ
                </a>
                <a class="nav-link text-white-50" href="staff.php">
                    <i class="bi bi-people me-1"></i> Nhân sự & Ca trực
                </a>
                <a class="nav-link text-white fw-semibold active" href="customers.php">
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

                <span class="text-light small d-none d-md-inline">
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

        <!-- THÔNG BÁO FLASH MESSAGE -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TIÊU ĐỀ + NÚT THAO TÁC NHANH -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div>
                <h3 class="fw-bold mb-1">Quản lý Khách hàng (CRM) & Danh sách đen</h3>
                <p class="text-muted mb-0">Hồ sơ khách hàng, phân loại thành viên VIP, theo dõi chi tiêu và chặn số điện thoại bùng hẹn (Blacklist)</p>
            </div>
            <div class="d-flex gap-2 mt-2 mt-md-0">
                <a href="users.php" class="btn btn-outline-primary">
                    <i class="bi bi-person-badge me-1"></i> Quản trị Tài khoản & Phân quyền
                </a>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#addBlacklistModal">
                    <i class="bi bi-shield-slash-fill me-1"></i> Thêm Vào Blacklist
                </button>
            </div>
        </div>

        <!-- 4 THẺ THỐNG KÊ (STAT CARDS) -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-primary border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">TỔNG KHÁCH HÀNG</p>
                            <h3 class="fw-bold mb-0 text-dark"><?= $stat_total_customers ?></h3>
                            <small class="text-muted">Theo số điện thoại duy nhất</small>
                        </div>
                        <div class="fs-1 text-primary"><i class="bi bi-people-fill"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-warning border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">KHÁCH HÀNG VIP</p>
                            <h3 class="fw-bold mb-0 text-warning"><?= $stat_vip_count ?></h3>
                            <small class="text-muted">Chi tiêu từ 1.000.000 đ</small>
                        </div>
                        <div class="fs-1 text-warning"><i class="bi bi-gem"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-success border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">TỔNG DOANH THU TÍCH LŨY</p>
                            <h4 class="fw-bold mb-0 text-success"><?= number_format($stat_total_revenue, 0, ',', '.') ?> đ</h4>
                            <small class="text-muted">Từ tất cả các buổi làm dịch vụ</small>
                        </div>
                        <div class="fs-1 text-success"><i class="bi bi-cash-stack"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-danger border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">DANH SÁCH ĐEN (BLACKLIST)</p>
                            <h3 class="fw-bold mb-0 text-danger"><?= $stat_blacklist_count ?></h3>
                            <small class="text-muted">Số điện thoại bị khóa đặt lịch</small>
                        </div>
                        <div class="fs-1 text-danger"><i class="bi bi-slash-circle-fill"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABS ĐIỀU HƯỚNG M5 -->
        <ul class="nav nav-tabs mb-4 border-bottom">
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'customers' ? 'active' : '' ?>" href="customers.php?tab=customers">
                    <i class="bi bi-people-fill me-2"></i>CSDL Khách Hàng & Chi Tiêu (<?= $stat_total_customers ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'blacklist' ? 'active' : '' ?>" href="customers.php?tab=blacklist">
                    <i class="bi bi-shield-slash-fill me-2 text-danger"></i>Danh Sách Đen / Blacklist (<?= $stat_blacklist_count ?>)
                </a>
            </li>
        </ul>

        <?php if ($active_tab === 'customers'): ?>
            <!-- =============================================================
                 TAB 1: CSDL KHÁCH HÀNG & PHÂN TÍCH CHI TIÊU (CRM - F5.4)
            ============================================================== -->

            <!-- THANH TÌM KIẾM, BỘ LỌC, SẮP XẾP VÀ PHÂN TRANG CHUẨN .SKILL -->
            <div class="card table-card bg-white mb-4">
                <div class="card-body p-3">
                    <form method="GET" action="customers.php" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="customers">

                        <!-- Tìm kiếm -->
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($search_q) ?>" placeholder="Tên khách, SĐT, Email...">
                            </div>
                        </div>

                        <!-- Lọc theo Phân loại khách -->
                        <div class="col-md-2">
                            <select class="form-select" name="type">
                                <option value="all" <?= $filter_type === 'all' ? 'selected' : '' ?>>-- Mọi hạng khách --</option>
                                <option value="vip" <?= $filter_type === 'vip' ? 'selected' : '' ?>>Khách VIP (Chi ≥ 1tr)</option>
                                <option value="regular" <?= $filter_type === 'regular' ? 'selected' : '' ?>>Khách quen (Đến ≥ 2 lần)</option>
                                <option value="new" <?= $filter_type === 'new' ? 'selected' : '' ?>>Khách mới (1 lần)</option>
                            </select>
                        </div>

                        <!-- Lọc theo Trạng thái Blacklist -->
                        <div class="col-md-2">
                            <select class="form-select" name="status">
                                <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>-- Trạng thái tài khoản --</option>
                                <option value="normal" <?= $filter_status === 'normal' ? 'selected' : '' ?>>Bình thường (Được đặt lịch)</option>
                                <option value="blacklisted" <?= $filter_status === 'blacklisted' ? 'selected' : '' ?>>Bị khóa Blacklist</option>
                            </select>
                        </div>

                        <!-- Sắp xếp -->
                        <div class="col-md-2">
                            <select class="form-select" name="sort">
                                <option value="spent_desc" <?= $sort_by === 'spent_desc' ? 'selected' : '' ?>>Chi tiêu nhiều nhất</option>
                                <option value="spent_asc" <?= $sort_by === 'spent_asc' ? 'selected' : '' ?>>Chi tiêu ít nhất</option>
                                <option value="completed_desc" <?= $sort_by === 'completed_desc' ? 'selected' : '' ?>>Số lần làm nhiều nhất</option>
                                <option value="cancelled_desc" <?= $sort_by === 'cancelled_desc' ? 'selected' : '' ?>>Hủy/bỏ hẹn nhiều nhất</option>
                                <option value="visit_desc" <?= $sort_by === 'visit_desc' ? 'selected' : '' ?>>Ngày ghé gần nhất</option>
                                <option value="name_asc" <?= $sort_by === 'name_asc' ? 'selected' : '' ?>>Tên khách A-Z</option>
                            </select>
                        </div>

                        <!-- Phân trang -->
                        <div class="col-md-1">
                            <select class="form-select" name="limit" title="Số lượng mỗi trang">
                                <option value="10" <?= $per_page_param === '10' ? 'selected' : '' ?>>10</option>
                                <option value="20" <?= $per_page_param === '20' ? 'selected' : '' ?>>20</option>
                                <option value="50" <?= $per_page_param === '50' ? 'selected' : '' ?>>50</option>
                                <option value="all" <?= $per_page_param === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            </select>
                        </div>

                        <!-- Nút Lọc & Reset -->
                        <div class="col-md-2 d-flex gap-1">
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i> Lọc</button>
                            <a href="customers.php?tab=customers" class="btn btn-outline-secondary" title="Đặt lại bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- BẢNG CSDL KHÁCH HÀNG -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-person-lines-fill me-2 text-primary"></i>Danh sách Khách hàng (<?= $total_records ?> kết quả)
                    </h5>
                    <span class="badge bg-light text-dark border">
                        <?= $stat_vip_count ?> Khách VIP | <?= $stat_blacklist_count ?> Bị chặn
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 50px;">#</th>
                                <th>Khách hàng</th>
                                <th>Số điện thoại</th>
                                <th>Email</th>
                                <th class="text-center">Số lần đặt</th>
                                <th class="text-center">Đã làm</th>
                                <th class="text-center">Hủy / Vắng</th>
                                <th class="text-end">Tổng chi tiêu</th>
                                <th>Ngày ghé gần nhất</th>
                                <th>Trạng thái</th>
                                <th class="text-end pe-4" style="width: 180px;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($customers)): ?>
                                <tr>
                                    <td colspan="11" class="text-center py-5 text-muted">
                                        <i class="bi bi-people display-5 d-block mb-3 text-secondary"></i>
                                        Không tìm thấy khách hàng nào phù hợp với bộ lọc hiện tại.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $idx => $c): ?>
                                    <?php 
                                    $is_vip = ((float)$c['total_spent'] >= 1000000);
                                    $is_black = !empty($c['blacklist_id']);
                                    ?>
                                    <tr class="<?= $is_black ? 'table-danger-subtle' : '' ?>">
                                        <td class="ps-4 text-muted fw-bold"><?= $offset + $idx + 1 ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="cust-avatar-sm">
                                                    <?= getInitials($c['customer_name']) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark">
                                                        <?= htmlspecialchars($c['customer_name']) ?>
                                                        <?php if ($is_vip): ?>
                                                            <span class="badge bg-warning text-dark ms-1" title="Khách hàng VIP"><i class="bi bi-gem"></i> VIP</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="tel:<?= htmlspecialchars($c['customer_phone']) ?>" class="text-decoration-none fw-semibold">
                                                <i class="bi bi-telephone text-primary me-1"></i><?= htmlspecialchars($c['customer_phone']) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <?php if (!empty($c['customer_email'])): ?>
                                                <small class="text-muted"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($c['customer_email']) ?></small>
                                            <?php else: ?>
                                                <span class="text-muted fst-italic small">Chưa có</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center fw-semibold"><?= (int)$c['total_bookings'] ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <?= (int)$c['completed_count'] ?> lần
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <?php if ((int)$c['cancelled_count'] > 0): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                    <?= (int)$c['cancelled_count'] ?> lần
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted small">0</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold <?= (float)$c['total_spent'] > 0 ? 'text-success' : 'text-muted' ?>">
                                            <?= number_format((float)$c['total_spent'], 0, ',', '.') ?> đ
                                        </td>
                                        <td>
                                            <?php if (!empty($c['last_visit_date'])): ?>
                                                <small class="text-dark fw-semibold"><?= date('d/m/Y', strtotime($c['last_visit_date'])) ?></small>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($is_black): ?>
                                                <span class="badge bg-danger" title="<?= htmlspecialchars($c['blacklist_reason'] ?? 'Bị khóa') ?>">
                                                    <i class="bi bi-slash-circle me-1"></i>Blacklist
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle me-1"></i>Bình thường
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end pe-4">
                                            <div class="btn-group btn-group-sm">
                                                <!-- Nút Xem chi tiết lịch sử (F5.3) -->
                                                <button 
                                                    type="button" 
                                                    class="btn btn-outline-primary view-history-btn"
                                                    data-phone="<?= htmlspecialchars($c['customer_phone']) ?>"
                                                    data-name="<?= htmlspecialchars($c['customer_name']) ?>"
                                                    title="Xem toàn bộ lịch sử các lần làm dịch vụ"
                                                >
                                                    <i class="bi bi-clock-history"></i> Lịch sử
                                                </button>

                                                <!-- Nút Thêm / Gỡ Blacklist (F5.5) -->
                                                <?php if ($is_black): ?>
                                                    <form method="POST" action="customers.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn gỡ số điện thoại <?= $c['customer_phone'] ?> khỏi Blacklist?');">
                                                        <input type="hidden" name="action" value="remove_blacklist">
                                                        <input type="hidden" name="phone" value="<?= htmlspecialchars($c['customer_phone']) ?>">
                                                        <button type="submit" class="btn btn-outline-success" title="Gỡ khỏi Blacklist để khách đặt lịch lại">
                                                            <i class="bi bi-unlock"></i> Gỡ
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <button 
                                                        type="button" 
                                                        class="btn btn-outline-danger open-blacklist-btn"
                                                        data-phone="<?= htmlspecialchars($c['customer_phone']) ?>"
                                                        data-name="<?= htmlspecialchars($c['customer_name']) ?>"
                                                        title="Đưa vào danh sách đen (Chặn đặt lịch)"
                                                    >
                                                        <i class="bi bi-slash-circle"></i> Khóa
                                                    </button>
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
                            Hiển thị từ <strong><?= $offset + 1 ?></strong> đến <strong><?= min($offset + $limit, $total_records) ?></strong> trên tổng số <strong><?= $total_records ?></strong> khách hàng
                        </span>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=customers&page=<?= $page - 1 ?>&q=<?= urlencode($search_q) ?>&type=<?= $filter_type ?>&status=<?= $filter_status ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>">&laquo; Trước</a>
                                </li>
                                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?tab=customers&page=<?= $p ?>&q=<?= urlencode($search_q) ?>&type=<?= $filter_type ?>&status=<?= $filter_status ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=customers&page=<?= $page + 1 ?>&q=<?= urlencode($search_q) ?>&type=<?= $filter_type ?>&status=<?= $filter_status ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>">Sau &raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <!-- =============================================================
                 TAB 2: QUẢN LÝ DANH SÁCH ĐEN (BLACKLIST - F5.5)
            ============================================================== -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="fw-bold mb-1 text-danger">
                            <i class="bi bi-shield-slash-fill me-2"></i>Danh Sách Đen / Blacklist (<?= count($blacklist_items) ?> số điện thoại)
                        </h5>
                        <p class="text-muted small mb-0">Các số điện thoại trong danh sách này sẽ bị chặn không thể đặt lịch hẹn mới tại trang Booking</p>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#addBlacklistModal">
                        <i class="bi bi-plus-lg me-1"></i> Thêm Số Điện Thoại Chặn
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 70px;">Mã</th>
                                <th>Số điện thoại bị chặn</th>
                                <th>Tên khách (nếu có)</th>
                                <th>Lý do chặn</th>
                                <th>Người thực hiện</th>
                                <th>Thời điểm chặn</th>
                                <th class="text-end pe-4" style="width: 140px;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($blacklist_items)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-shield-check display-4 d-block mb-3 text-success"></i>
                                        Tuyệt vời! Hiện tại không có số điện thoại nào trong Danh sách đen.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($blacklist_items as $bl): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-muted">#<?= $bl['id'] ?></td>
                                        <td>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fs-6">
                                                <i class="bi bi-telephone-x me-1"></i><?= htmlspecialchars($bl['phone']) ?>
                                            </span>
                                        </td>
                                        <td><strong><?= htmlspecialchars($bl['customer_name'] ?? 'Chưa rõ') ?></strong></td>
                                        <td>
                                            <span class="text-danger small fw-semibold">
                                                <i class="bi bi-exclamation-triangle-fill me-1"></i><?= htmlspecialchars($bl['reason'] ?? 'Đặt ảo / Bom hàng') ?>
                                            </span>
                                        </td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($bl['created_by'] ?? 'Admin') ?></span></td>
                                        <td><small class="text-muted"><?= date('d/m/Y H:i', strtotime($bl['created_at'])) ?></small></td>
                                        <td class="text-end pe-4">
                                            <form method="POST" action="customers.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn gỡ số điện thoại <?= $bl['phone'] ?> khỏi Blacklist?');">
                                                <input type="hidden" name="action" value="remove_blacklist">
                                                <input type="hidden" name="phone" value="<?= htmlspecialchars($bl['phone']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Gỡ chặn">
                                                    <i class="bi bi-unlock me-1"></i> Gỡ chặn
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php endif; ?>

    </div>

    <!-- ==========================================
         MODAL THÊM VÀO BLACKLIST (F5.5)
    =========================================== -->
    <div class="modal fade" id="addBlacklistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-shield-slash-fill me-1"></i> Thêm Vào Danh Sách Đen (Blacklist)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="customers.php">
                    <input type="hidden" name="action" value="add_blacklist">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Số điện thoại cần chặn <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" name="phone" id="blModalPhone" 
                                   placeholder="Ví dụ: 0901234567" 
                                   pattern="0[3|5|7|8|9][0-9]{8}" maxlength="10" minlength="10"
                                   title="Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09"
                                   oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                            <div class="form-text text-muted small">Nhập đúng 10 chữ số. Số điện thoại này sẽ bị chặn không thể đặt lịch hẹn mới tại trang Booking.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên khách hàng (tùy chọn)</label>
                            <input type="text" class="form-control" name="customer_name" id="blModalName" placeholder="Tên khách để nhận biết">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Lý do đưa vào Blacklist <span class="text-danger">*</span></label>
                            <select class="form-select" name="reason" id="blModalReason">
                                <option value="Bùng hẹn / Không đến không báo trước (No-show)">Bùng hẹn / Không đến không báo trước (No-show)</option>
                                <option value="Đặt lịch ảo liên tục nhiều lần">Đặt lịch ảo liên tục nhiều lần</option>
                                <option value="Thái độ khiếm nhã / Gian lận thông tin">Thái độ khiếm nhã / Gian lận thông tin</option>
                                <option value="Yêu cầu riêng của chủ tiệm">Yêu cầu riêng của chủ tiệm</option>
                            </select>
                        </div>

                        <div class="alert alert-warning small mb-0">
                            <i class="bi bi-info-circle me-1"></i> <strong>Quy chuẩn CRM:</strong> Hệ thống chỉ cho phép đưa vào Blacklist những số điện thoại <strong>đã từng đặt lịch hoặc có tài khoản thành viên</strong> tại Salon.
                            <div class="mt-1 text-muted">
                                💡 <em>Mẹo nhanh:</em> Bạn có thể bấm trực tiếp nút màu đỏ <strong>[Khóa]</strong> ngay trên dòng khách hàng ở Tab 1 để tự động điền Tên và SĐT nhanh nhất.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-danger"><i class="bi bi-lock-fill me-1"></i> Xác Nhận Khóa Blacklist</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL XEM LỊCH SỬ CHI TIẾT KHÁCH HÀNG (F5.3)
    =========================================== -->
    <div class="modal fade" id="customerHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-clock-history me-1 text-primary"></i> Lịch Sử Khách Hàng: <span id="histCustName"></span> (<span id="histCustPhone"></span>)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4" id="histModalBody">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                        <div class="mt-2 text-muted">Đang tải lịch sử khách hàng...</div>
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

    <!-- Script mở modal Lịch sử & Blacklist -->
    <script>
        // Mở modal Blacklist từ nút bấm trong bảng
        document.querySelectorAll('.open-blacklist-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('blModalPhone').value = this.dataset.phone;
                document.getElementById('blModalName').value = this.dataset.name || '';
                const modal = new bootstrap.Modal(document.getElementById('addBlacklistModal'));
                modal.show();
            });
        });

        // Mở modal Lịch sử khách hàng (F5.3)
        function escapeHtml(text) {
            if (!text) return '';
            return String(text).replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        }

        document.querySelectorAll('.view-history-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const phone = this.dataset.phone;
                const name = this.dataset.name;
                document.getElementById('histCustName').textContent = name;
                document.getElementById('histCustPhone').textContent = phone;
                const body = document.getElementById('histModalBody');
                body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><div class="mt-2 text-muted">Đang tải lịch sử khách hàng...</div></div>';

                const modal = new bootstrap.Modal(document.getElementById('customerHistoryModal'));
                modal.show();

                fetch(`customers.php?action=get_customer_history&phone=${encodeURIComponent(phone)}`)
                    .then(res => res.json())
                    .then(data => {
                        if (!data || data.length === 0) {
                            body.innerHTML = '<div class="alert alert-secondary text-center mb-0">Không có dữ liệu lịch hẹn nào cho số điện thoại này.</div>';
                            return;
                        }

                        let html = `
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Mã đơn</th>
                                            <th>Ngày & Giờ</th>
                                            <th>Dịch vụ</th>
                                            <th>Chuyên viên</th>
                                            <th class="text-end">Tổng tiền</th>
                                            <th class="text-center">Trạng thái</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                        `;

                        data.forEach(item => {
                            let statusBadge = '';
                            switch(item.status) {
                                case 'completed': statusBadge = '<span class="badge bg-success">Hoàn thành</span>'; break;
                                case 'cancelled': statusBadge = '<span class="badge bg-danger">Đã hủy</span>'; break;
                                case 'in_progress': statusBadge = '<span class="badge bg-info text-dark">Đang làm</span>'; break;
                                case 'confirmed': statusBadge = '<span class="badge bg-primary">Đã duyệt</span>'; break;
                                default: statusBadge = '<span class="badge bg-warning text-dark">Chờ duyệt</span>';
                            }

                            html += `
                                <tr>
                                    <td class="fw-bold">#${item.id}</td>
                                    <td>${escapeHtml(item.appointment_date)} <small class="text-muted">${escapeHtml(item.appointment_time.substr(0, 5))}</small></td>
                                    <td class="fw-semibold">${escapeHtml(item.service_names)}</td>
                                    <td>${escapeHtml(item.staff_name || 'Tự động')}</td>
                                    <td class="text-end fw-bold text-success">${Number(item.total_price).toLocaleString('vi-VN')} đ</td>
                                    <td class="text-center">${statusBadge}</td>
                                </tr>
                            `;
                        });

                        html += `
                                    </tbody>
                                </table>
                            </div>
                        `;
                        body.innerHTML = html;
                    })
                    .catch(err => {
                        body.innerHTML = '<div class="alert alert-danger mb-0">Lỗi khi tải lịch sử: ' + escapeHtml(err.message) + '</div>';
                    });
            });
        });
    </script>

</body>

</html>
