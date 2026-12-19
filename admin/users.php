<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Chỉ tài khoản có vai trò 'admin' (Super Admin) hoặc 'manager' mới được quản lý người dùng
check_admin_permission(['admin', 'manager']);

$is_super_admin = (($_SESSION['role'] ?? '') === 'admin');
$message = '';
$message_type = 'success';

// =========================================================================
// XỬ LÝ CÁC THAO TÁC POST (F5.6 RBAC & TÀI KHOẢN)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. THÊM TÀI KHOẢN MỚI
    if ($action === 'create_user') {
        $username  = trim($_POST['username'] ?? '');
        $password  = trim($_POST['password'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $role      = trim($_POST['role'] ?? 'staff');
        $staff_id  = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
        $status    = isset($_POST['status']) ? (int)$_POST['status'] : 1;

        $valid_roles = ['admin', 'manager', 'receptionist', 'staff', 'customer'];

        if (empty($username) || empty($password) || empty($full_name)) {
            $message = 'Vui lòng nhập đầy đủ Tên đăng nhập, Mật khẩu và Họ tên.';
            $message_type = 'danger';
        } elseif (!in_array($role, $valid_roles, true)) {
            $message = 'Vai trò tài khoản không hợp lệ.';
            $message_type = 'danger';
        } elseif (!$is_super_admin && in_array($role, ['admin', 'manager'], true)) {
            $message = 'Chỉ Super Admin mới có quyền tạo tài khoản Quản trị cấp cao!';
            $message_type = 'danger';
        } else {
            try {
                // Kiểm tra trùng username
                $chk_stmt = $pdo->prepare("SELECT id FROM users WHERE username = :uname LIMIT 1");
                $chk_stmt->execute([':uname' => $username]);
                if ($chk_stmt->fetch()) {
                    $message = "Tên đăng nhập \"$username\" đã tồn tại. Vui lòng chọn tên khác.";
                    $message_type = 'danger';
                } elseif (!empty($phone) && ($chk_p = $pdo->prepare("SELECT id, username FROM users WHERE phone = :p LIMIT 1")) && $chk_p->execute([':p' => $phone]) && ($exist_p = $chk_p->fetch())) {
                    $message = "Số điện thoại \"$phone\" đã được dùng cho tài khoản \"{$exist_p['username']}\". Không thể đăng ký trùng!";
                    $message_type = 'danger';
                } elseif ($role === 'staff' && $staff_id > 0 && ($chk_sid = $pdo->prepare("SELECT id, username FROM users WHERE staff_id = :sid LIMIT 1")) && $chk_sid->execute([':sid' => $staff_id]) && ($exist_sid = $chk_sid->fetch())) {
                    $message = "Nhân viên này đã được liên kết với tài khoản \"{$exist_sid['username']}\" rồi. Mỗi nhân viên chỉ được liên kết 1 tài khoản!";
                    $message_type = 'danger';
                } else {
                    $pdo->beginTransaction();
                    $hashed_pwd = password_hash($password, PASSWORD_BCRYPT);
                    $ins_stmt = $pdo->prepare("
                        INSERT INTO users (username, password, full_name, email, phone, role, staff_id, status)
                        VALUES (:username, :password, :full_name, :email, :phone, :role, :staff_id, :status)
                    ");
                    $ins_stmt->execute([
                        ':username'  => $username,
                        ':password'  => $hashed_pwd,
                        ':full_name' => $full_name,
                        ':email'     => !empty($email) ? $email : null,
                        ':phone'     => !empty($phone) ? $phone : null,
                        ':role'      => $role,
                        ':staff_id'  => ($role === 'staff') ? $staff_id : null,
                        ':status'    => $status
                    ]);
                    $pdo->commit();
                    $message = "Đã tạo tài khoản \"$username\" ($full_name) thành công!";
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = "Lỗi khi tạo tài khoản: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 2. CẬP NHẬT TÀI KHOẢN
    elseif ($action === 'edit_user') {
        $user_id   = (int)($_POST['user_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $role      = trim($_POST['role'] ?? '');
        $staff_id  = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
        $status    = isset($_POST['status']) ? (int)$_POST['status'] : 1;

        $valid_roles = ['admin', 'manager', 'receptionist', 'staff', 'customer'];

        if ($user_id <= 0 || empty($full_name) || !in_array($role, $valid_roles, true)) {
            $message = 'Thông tin cập nhật không hợp lệ.';
            $message_type = 'danger';
        } elseif (!$is_super_admin && ($role === 'admin' || $user_id === 1)) {
            $message = 'Bạn không có quyền thay đổi thông tin của Super Admin!';
            $message_type = 'danger';
        } else {
            try {
                // Kiểm tra trùng SĐT với tài khoản khác
                if (!empty($phone)) {
                    $chk_p = $pdo->prepare("SELECT id, username FROM users WHERE phone = :p AND id != :id LIMIT 1");
                    $chk_p->execute([':p' => $phone, ':id' => $user_id]);
                    if ($exist_p = $chk_p->fetch()) {
                        $message = "Số điện thoại \"$phone\" đã thuộc về tài khoản khác (\"{$exist_p['username']}\")!";
                        $message_type = 'danger';
                    }
                }

                if ($role === 'staff' && $staff_id > 0 && empty($message)) {
                    $chk_sid = $pdo->prepare("SELECT id, username FROM users WHERE staff_id = :sid AND id != :id LIMIT 1");
                    $chk_sid->execute([':sid' => $staff_id, ':id' => $user_id]);
                    if ($exist_sid = $chk_sid->fetch()) {
                        $message = "Nhân viên này đã được liên kết với tài khoản khác (\"{$exist_sid['username']}\")!";
                        $message_type = 'danger';
                    }
                }

                if (empty($message)) {
                    $pdo->beginTransaction();
                    $upd_stmt = $pdo->prepare("
                        UPDATE users 
                        SET full_name = :full_name,
                            email = :email,
                            phone = :phone,
                            role = :role,
                            staff_id = :staff_id,
                            status = :status
                        WHERE id = :id
                    ");
                    $upd_stmt->execute([
                        ':full_name' => $full_name,
                        ':email'     => !empty($email) ? $email : null,
                        ':phone'     => !empty($phone) ? $phone : null,
                        ':role'      => $role,
                        ':staff_id'  => ($role === 'staff') ? $staff_id : null,
                        ':status'    => $status,
                        ':id'        => $user_id
                    ]);
                    $pdo->commit();
                    $message = "Đã cập nhật thông tin tài khoản #$user_id thành công!";
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = "Lỗi khi cập nhật tài khoản: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 3. ĐẶT LẠI MẬT KHẨU
    elseif ($action === 'reset_password') {
        $user_id      = (int)($_POST['user_id'] ?? 0);
        $new_password = trim($_POST['new_password'] ?? '');

        if ($user_id <= 0 || empty($new_password)) {
            $message = 'Vui lòng nhập mật khẩu mới.';
            $message_type = 'danger';
        } elseif (!$is_super_admin && $user_id === 1) {
            $message = 'Chỉ Super Admin mới có quyền đổi mật khẩu của tài khoản gốc!';
            $message_type = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $hashed_pwd = password_hash($new_password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("UPDATE users SET password = :pwd WHERE id = :id");
                $stmt->execute([':pwd' => $hashed_pwd, ':id' => $user_id]);
                $pdo->commit();
                $message = "Đã đổi mật khẩu cho tài khoản #$user_id thành công!";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = "Lỗi khi đổi mật khẩu: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 4. KHÓA / KÍCH HOẠT TÀI KHOẢN (TOGGLE STATUS)
    elseif ($action === 'toggle_status') {
        $user_id    = (int)($_POST['user_id'] ?? 0);
        $new_status = (int)($_POST['new_status'] ?? 1);

        if ($user_id === (int)$_SESSION['user_id']) {
            $message = 'Bạn không thể tự khóa tài khoản mà mình đang đăng nhập!';
            $message_type = 'danger';
        } elseif ($user_id === 1 && !$is_super_admin) {
            $message = 'Không thể khóa tài khoản Super Admin gốc!';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE users SET status = :status WHERE id = :id");
                $stmt->execute([':status' => $new_status, ':id' => $user_id]);
                $action_name = ($new_status === 1) ? 'Kích hoạt' : 'Khóa';
                $message = "Đã $action_name tài khoản #$user_id thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi cập nhật trạng thái: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 5. XÓA TÀI KHOẢN
    elseif ($action === 'delete_user') {
        $user_id = (int)($_POST['user_id'] ?? 0);

        if ($user_id === (int)$_SESSION['user_id']) {
            $message = 'Bạn không thể tự xóa tài khoản của chính mình!';
            $message_type = 'danger';
        } elseif ($user_id === 1) {
            $message = 'Không thể xóa tài khoản Super Admin mặc định!';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $stmt->execute([':id' => $user_id]);
                $message = "Đã xóa tài khoản #$user_id vĩnh viễn!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi xóa tài khoản: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// =========================================================================
// THỐNG KÊ VAI TRÒ
// =========================================================================
try {
    $stat_total = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stat_active = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 1")->fetchColumn();
    $stat_admin = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('admin','manager')")->fetchColumn();
    $stat_staff = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('receptionist','staff')")->fetchColumn();
    $stat_customer = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
} catch (PDOException $e) {
    $stat_total = $stat_active = $stat_admin = $stat_staff = $stat_customer = 0;
}

// LẤY DANH SÁCH THỢ ĐỂ LIÊN KẾT TÀI KHOẢN (STAFF DROPDOWN)
try {
    $staff_list = $pdo->query("SELECT id, full_name, position FROM staff WHERE status = 1 ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $staff_list = [];
}

// =========================================================================
// BỘ LỌC, TÌM KIẾM, SẮP XẾP, PHÂN TRANG (CHUẨN .SKILL)
// =========================================================================
$search = trim($_GET['search'] ?? '');
$role_filter = trim($_GET['role'] ?? 'all');
$status_filter = trim($_GET['status'] ?? 'all');
$sort = trim($_GET['sort'] ?? 'id_desc');
$per_page_param = trim($_GET['per_page'] ?? '10');
$page = max(1, (int)($_GET['page'] ?? 1));

$where = ["1=1"];
$params = [];

if (!empty($search)) {
    $where[] = "(u.username LIKE :s OR u.full_name LIKE :s OR u.email LIKE :s OR u.phone LIKE :s)";
    $params[':s'] = "%$search%";
}

if ($role_filter !== 'all' && in_array($role_filter, ['admin', 'manager', 'receptionist', 'staff', 'customer'], true)) {
    $where[] = "u.role = :role";
    $params[':role'] = $role_filter;
}

if ($status_filter !== 'all' && ($status_filter === '1' || $status_filter === '0')) {
    $where[] = "u.status = :status";
    $params[':status'] = (int)$status_filter;
}

$where_sql = implode(' AND ', $where);

// Sort
$order_sql = match ($sort) {
    'id_asc'        => 'u.id ASC',
    'name_asc'      => 'u.full_name ASC',
    'name_desc'     => 'u.full_name DESC',
    'username_asc'  => 'u.username ASC',
    'role_asc'      => 'u.role ASC, u.id DESC',
    default         => 'u.id DESC'
};

// Đếm tổng số bản ghi
$count_sql = "SELECT COUNT(*) FROM users u WHERE $where_sql";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();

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

// Lấy danh sách users
$users = [];
try {
    $user_sql = "
        SELECT u.*, s.full_name AS linked_staff_name, s.position AS linked_staff_position
        FROM users u
        LEFT JOIN staff s ON u.staff_id = s.id
        WHERE $where_sql
        ORDER BY $order_sql
        LIMIT $limit OFFSET $offset
    ";
    $stmt = $pdo->prepare($user_sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $users = [];
}

// Helper Avatar Initial an toàn (tránh lỗi mb_substr trên Windows CLI)
function getUserAvatarInitial($name) {
    $name = trim($name ?? '');
    if (empty($name)) return 'U';
    if (function_exists('mb_substr')) {
        return function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(mb_substr($name, 0, 1, 'UTF-8'));
    }
    return strtoupper(substr($name, 0, 1));
}

// Helper Role Name & Badge
function getRoleBadge($role) {
    return match ($role) {
        'admin'        => '<span class="badge bg-danger"><i class="bi bi-shield-lock-fill me-1"></i> Super Admin</span>',
        'manager'      => '<span class="badge bg-primary"><i class="bi bi-person-badge-fill me-1"></i> Quản lý</span>',
        'receptionist' => '<span class="badge bg-info text-dark"><i class="bi bi-headset me-1"></i> Lễ tân</span>',
        'staff'        => '<span class="badge bg-warning text-dark"><i class="bi bi-scissors me-1"></i> Nhân viên thợ</span>',
        'customer'     => '<span class="badge bg-success"><i class="bi bi-person-fill me-1"></i> Khách hàng</span>',
        default        => '<span class="badge bg-secondary">' . htmlspecialchars($role) . '</span>'
    };
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Phân quyền & Quản lý Tài khoản (RBAC) - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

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
        .user-avatar-sm {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4f46e5, #06b6d4);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            flex-shrink: 0;
        }
        .rbac-table th, .rbac-table td {
            vertical-align: middle;
            font-size: 0.9rem;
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
                <a class="nav-link text-white-50" href="customers.php">
                    <i class="bi bi-person-lines-fill me-1 text-info"></i> Khách hàng & CRM
                </a>
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh giá
                </a>
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Thống kê
                </a>
                <a class="nav-link text-white fw-semibold active" href="users.php">
                    <i class="bi bi-shield-check me-1 text-success"></i> Tài khoản & RBAC
                </a>
                <a class="nav-link text-white-50" href="settings.php">
                    <i class="bi bi-gear-fill me-1 text-warning"></i> Cấu hình
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <!-- Chuông thông báo thời gian thực -->
                <button type="button" class="btn btn-outline-light btn-sm position-relative" id="testChimeBtn" title="Bấm để thử chuông thông báo">
                    <i class="bi bi-bell-fill text-warning"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navbarNotifBadge" style="display:none;">0</span>
                </button>

                <span class="text-light small d-none d-md-inline">
                    Xin chào, <strong><?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?></strong> 
                    <span class="badge bg-secondary"><?= strtoupper($_SESSION['role'] ?? 'ADMIN') ?></span>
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
                <i class="bi <?= ($message_type === 'success') ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TRANG -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-shield-lock-fill text-primary me-2"></i>Phân Quyền & Quản Lý Tài Khoản (RBAC)
                </h3>
                <p class="text-muted mb-0 small">
                    Quản lý tài khoản Super Admin, Quản lý, Lễ tân, Thợ và Khách hàng theo vai trò hệ thống
                </p>
            </div>
            <div class="d-flex gap-2 mt-3 mt-md-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#rbacMatrixModal">
                    <i class="bi bi-diagram-3 me-1"></i> Ma Trận Quyền Hạn (RBAC Matrix)
                </button>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="bi bi-person-plus-fill me-1"></i> Tạo Tài Khoản Mới
                </button>
            </div>
        </div>

        <!-- THỐNG KÊ TỔNG QUAN TÀI KHOẢN -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Tổng Tài Khoản</div>
                            <div class="fs-4 fw-bold text-dark mt-1"><?= number_format($stat_total) ?></div>
                        </div>
                        <div class="p-3 bg-light rounded-circle text-primary fs-4">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Đang Hoạt Động</div>
                            <div class="fs-4 fw-bold text-success mt-1"><?= number_format($stat_active) ?></div>
                        </div>
                        <div class="p-3 bg-success-subtle rounded-circle text-success fs-4">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Quản Trị & Lễ Tân</div>
                            <div class="fs-4 fw-bold text-info mt-1"><?= number_format($stat_admin + $stat_staff) ?></div>
                        </div>
                        <div class="p-3 bg-info-subtle rounded-circle text-info fs-4">
                            <i class="bi bi-person-gear"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted small fw-semibold">Khách Hàng Đăng Ký</div>
                            <div class="fs-4 fw-bold text-purple mt-1" style="color: #6f42c1;"><?= number_format($stat_customer) ?></div>
                        </div>
                        <div class="p-3 rounded-circle fs-4" style="background-color: #f3e8ff; color: #6f42c1;">
                            <i class="bi bi-person-heart"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BẢNG TÀI KHOẢN VỚI TÌM KIẾM, BỘ LỌC, SẮP XẾP, PHÂN TRANG -->
        <div class="card table-card bg-white">
            <div class="card-body p-3 p-md-4">

                <!-- THANH TÌM KIẾM & BỘ LỌC -->
                <form method="GET" action="users.php" class="row g-2 mb-3 align-items-center">
                    <div class="col-md-4 col-sm-12">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0">
                                <i class="bi bi-search text-muted"></i>
                            </span>
                            <input type="text" name="search" class="form-control border-start-0 ps-0" 
                                   placeholder="Tìm tên, username, SĐT, email..." 
                                   value="<?= htmlspecialchars($search) ?>">
                        </div>
                    </div>

                    <!-- Lọc Vai trò -->
                    <div class="col-md-2 col-6">
                        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= ($role_filter === 'all') ? 'selected' : '' ?>>-- Tất cả vai trò --</option>
                            <option value="admin" <?= ($role_filter === 'admin') ? 'selected' : '' ?>>Super Admin</option>
                            <option value="manager" <?= ($role_filter === 'manager') ? 'selected' : '' ?>>Quản lý</option>
                            <option value="receptionist" <?= ($role_filter === 'receptionist') ? 'selected' : '' ?>>Lễ tân</option>
                            <option value="staff" <?= ($role_filter === 'staff') ? 'selected' : '' ?>>Nhân viên thợ</option>
                            <option value="customer" <?= ($role_filter === 'customer') ? 'selected' : '' ?>>Khách hàng</option>
                        </select>
                    </div>

                    <!-- Lọc Trạng thái -->
                    <div class="col-md-2 col-6">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="all" <?= ($status_filter === 'all') ? 'selected' : '' ?>>-- Trạng thái --</option>
                            <option value="1" <?= ($status_filter === '1') ? 'selected' : '' ?>>🟢 Hoạt động</option>
                            <option value="0" <?= ($status_filter === '0') ? 'selected' : '' ?>>🔴 Đang khóa</option>
                        </select>
                    </div>

                    <!-- Sắp xếp -->
                    <div class="col-md-2 col-6">
                        <select name="sort" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="id_desc" <?= ($sort === 'id_desc') ? 'selected' : '' ?>>Mới nhất</option>
                            <option value="id_asc" <?= ($sort === 'id_asc') ? 'selected' : '' ?>>Cũ nhất</option>
                            <option value="name_asc" <?= ($sort === 'name_asc') ? 'selected' : '' ?>>Họ tên A-Z</option>
                            <option value="username_asc" <?= ($sort === 'username_asc') ? 'selected' : '' ?>>Username A-Z</option>
                            <option value="role_asc" <?= ($sort === 'role_asc') ? 'selected' : '' ?>>Theo vai trò</option>
                        </select>
                    </div>

                    <!-- Số bản ghi/trang -->
                    <div class="col-md-1 col-3">
                        <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()" title="Bản ghi / trang">
                            <option value="10" <?= ($per_page_param === '10') ? 'selected' : '' ?>>10 / tr</option>
                            <option value="20" <?= ($per_page_param === '20') ? 'selected' : '' ?>>20 / tr</option>
                            <option value="50" <?= ($per_page_param === '50') ? 'selected' : '' ?>>50 / tr</option>
                            <option value="all" <?= ($per_page_param === 'all') ? 'selected' : '' ?>>Tất cả</option>
                        </select>
                    </div>

                    <div class="col-md-1 col-3 text-end">
                        <a href="users.php" class="btn btn-outline-secondary btn-sm w-100" title="Đặt lại bộ lọc">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    </div>
                </form>

                <!-- BẢNG DỮ LIỆU -->
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#ID</th>
                                <th>Người Dùng / Username</th>
                                <th>Liên Hệ</th>
                                <th>Vai Trò (RBAC)</th>
                                <th>Liên Kết Thợ</th>
                                <th>Trạng Thái</th>
                                <th>Ngày Tạo</th>
                                <th class="text-center" style="width: 170px;">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
                                        Không tìm thấy tài khoản nào phù hợp với bộ lọc.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td class="fw-bold text-muted"><?= $u['id'] ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="user-avatar-sm">
                                                    <?= getUserAvatarInitial($u['full_name'] ?? $u['username']) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($u['full_name'] ?? $u['username']) ?></div>
                                                    <div class="text-muted small">
                                                        <code>@<?= htmlspecialchars($u['username']) ?></code>
                                                        <?php if (isset($_SESSION['user_id']) && $u['id'] === (int)$_SESSION['user_id']): ?>
                                                            <span class="badge bg-secondary-subtle text-secondary ms-1">Đang đăng nhập</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div><i class="bi bi-telephone text-muted me-1"></i><?= htmlspecialchars($u['phone'] ?: 'Chưa có') ?></div>
                                            <div class="small text-muted"><i class="bi bi-envelope text-muted me-1"></i><?= htmlspecialchars($u['email'] ?: 'Chưa có') ?></div>
                                        </td>
                                        <td>
                                            <?= getRoleBadge($u['role']) ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($u['linked_staff_name'])): ?>
                                                <span class="badge bg-light text-dark border">
                                                    <i class="bi bi-link-45deg text-primary"></i> <?= htmlspecialchars($u['linked_staff_name']) ?>
                                                    <small class="text-muted">(<?= htmlspecialchars($u['linked_staff_position'] ?? '') ?>)</small>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ((int)$u['status'] === 1): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                    <i class="bi bi-check-circle me-1"></i> Hoạt động
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                    <i class="bi bi-lock-fill me-1"></i> Bị khóa
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted">
                                            <?= !empty($u['created_at']) ? date('d/m/Y H:i', strtotime($u['created_at'])) : '—' ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm">
                                                <!-- Nút Sửa -->
                                                <button type="button" class="btn btn-outline-primary" title="Sửa thông tin" 
                                                        onclick='openEditUserModal(<?= json_encode($u) ?>)'>
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>

                                                <!-- Nút Đổi Mật Khẩu -->
                                                <button type="button" class="btn btn-outline-secondary" title="Đổi mật khẩu"
                                                        onclick="openResetPwdModal(<?= $u['id'] ?>, '<?= htmlspecialchars(addslashes($u['username'])) ?>')">
                                                    <i class="bi bi-key-fill text-warning"></i>
                                                </button>

                                                <!-- Nút Khóa / Mở Khóa -->
                                                <?php if (!isset($_SESSION['user_id']) || $u['id'] !== (int)$_SESSION['user_id']): ?>
                                                    <?php if ((int)$u['status'] === 1): ?>
                                                        <form method="POST" action="users.php" class="d-inline" onsubmit="return confirm('Bạn có chắc chắn muốn khóa tài khoản này? Người này sẽ không thể đăng nhập!');">
                                                            <input type="hidden" name="action" value="toggle_status">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <input type="hidden" name="new_status" value="0">
                                                            <button type="submit" class="btn btn-outline-warning" title="Khóa tài khoản">
                                                                <i class="bi bi-lock"></i>
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" action="users.php" class="d-inline" onsubmit="return confirm('Mở khóa tài khoản này?');">
                                                            <input type="hidden" name="action" value="toggle_status">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <input type="hidden" name="new_status" value="1">
                                                            <button type="submit" class="btn btn-outline-success" title="Mở khóa tài khoản">
                                                                <i class="bi bi-unlock"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <!-- Nút Xóa -->
                                                    <?php if ($u['id'] !== 1): ?>
                                                        <form method="POST" action="users.php" class="d-inline" onsubmit="return confirm('CẢNH BÁO: Xóa tài khoản vĩnh viễn? Hành động này không thể hoàn tác!');">
                                                            <input type="hidden" name="action" value="delete_user">
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <button type="submit" class="btn btn-outline-danger" title="Xóa tài khoản">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PHÂN TRANG THEO CHUẨN .SKILL -->
                <div class="d-flex flex-wrap justify-content-between align-items-center mt-3 pt-3 border-top text-muted small">
                    <div>
                        Hiển thị <strong><?= count($users) ?></strong> / <strong><?= number_format($total_records) ?></strong> tài khoản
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

    <!-- ========================================================================= -->
    <!-- MODAL THÊM TÀI KHOẢN MỚI (F5.6) -->
    <!-- ========================================================================= -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="users.php">
                    <input type="hidden" name="action" value="create_user">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-person-plus-fill me-2"></i>Thêm Tài Khoản Mới
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên Đăng Nhập <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" placeholder="ví dụ: letan_linh, quanly_nam..." required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Mật Khẩu <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" name="password" id="new_user_password" class="form-control" placeholder="Nhập mật khẩu khởi tạo" required>
                                <button class="btn btn-outline-secondary" type="button" onclick="toggleAddUserPassword()" title="Hiện/ẩn mật khẩu">
                                    <i class="bi bi-eye" id="toggleAddUserPwdIcon"></i>
                                </button>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Họ Và Tên <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" placeholder="Họ và tên nhân sự hoặc khách" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-bold">Số Điện Thoại</label>
                                <input type="text" name="phone" class="form-control" placeholder="09xxxxxxxx">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-bold">Email</label>
                                <input type="email" name="email" class="form-control" placeholder="user@gmail.com">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Vai Trò Phân Quyền (RBAC) <span class="text-danger">*</span></label>
                            <select name="role" id="new_role_select" class="form-select" onchange="toggleStaffSelect('new')" required>
                                <?php if ($is_super_admin): ?>
                                    <option value="admin">🔴 Super Admin (Toàn quyền hệ thống)</option>
                                    <option value="manager">🔵 Quản lý (Điều hành & Báo cáo)</option>
                                <?php endif; ?>
                                <option value="receptionist">🟣 Lễ tân (Lịch hẹn, CRM, Blacklist)</option>
                                <option value="staff" selected>🟡 Nhân viên thợ (Lịch phân công, Đánh giá)</option>
                                <option value="customer">🟢 Khách hàng (Đặt lịch online)</option>
                            </select>
                        </div>
                        <div class="mb-3" id="new_staff_link_group">
                            <label class="form-label fw-bold">Liên Kết Hồ Sơ Thợ</label>
                            <select name="staff_id" class="form-select">
                                <option value="">-- Không liên kết --</option>
                                <?php foreach ($staff_list as $st): ?>
                                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Chọn hồ sơ thợ tương ứng để nhân viên này xem lịch ca trực và khách đánh giá của mình.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Trạng Thái</label>
                            <select name="status" class="form-select">
                                <option value="1" selected>🟢 Hoạt động</option>
                                <option value="0">🔴 Tạm khóa</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary fw-semibold">
                            <i class="bi bi-save me-1"></i> Lưu Tài Khoản
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- MODAL SỬA TÀI KHOẢN (F5.6) -->
    <!-- ========================================================================= -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="users.php">
                    <input type="hidden" name="action" value="edit_user">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-pencil-square me-2"></i>Chỉnh Sửa Tài Khoản
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label text-muted small">Tên Đăng Nhập (Cố định)</label>
                            <input type="text" id="edit_username" class="form-control bg-light" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Họ Và Tên <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-bold">Số Điện Thoại</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-bold">Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Vai Trò (RBAC) <span class="text-danger">*</span></label>
                            <select name="role" id="edit_role" class="form-select" onchange="toggleStaffSelect('edit')" required>
                                <?php if ($is_super_admin): ?>
                                    <option value="admin">🔴 Super Admin (Toàn quyền hệ thống)</option>
                                    <option value="manager">🔵 Quản lý (Điều hành & Báo cáo)</option>
                                <?php endif; ?>
                                <option value="receptionist">🟣 Lễ tân (Lịch hẹn, CRM, Blacklist)</option>
                                <option value="staff">🟡 Nhân viên thợ (Lịch phân công, Đánh giá)</option>
                                <option value="customer">🟢 Khách hàng (Đặt lịch online)</option>
                            </select>
                        </div>
                        <div class="mb-3" id="edit_staff_link_group">
                            <label class="form-label fw-bold">Liên Kết Hồ Sơ Thợ</label>
                            <select name="staff_id" id="edit_staff_id" class="form-select">
                                <option value="">-- Không liên kết --</option>
                                <?php foreach ($staff_list as $st): ?>
                                    <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Trạng Thái</label>
                            <select name="status" id="edit_status" class="form-select">
                                <option value="1">🟢 Hoạt động</option>
                                <option value="0">🔴 Tạm khóa</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Lưu Thay Đổi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- MODAL ĐẶT LẠI MẬT KHẨU (RESET PASSWORD) -->
    <!-- ========================================================================= -->
    <div class="modal fade" id="resetPwdModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow border-0">
                <form method="POST" action="users.php" id="resetPwdForm">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" id="reset_user_id">
                    <div class="modal-header bg-warning text-dark">
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-key-fill me-2"></i>Đổi / Reset Mật Khẩu
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="d-flex align-items-center mb-3 p-3 bg-light rounded border">
                            <i class="bi bi-person-circle fs-2 text-primary me-3"></i>
                            <div>
                                <small class="text-muted d-block">Đặt lại mật khẩu cho tài khoản:</small>
                                <strong id="reset_username_text" class="text-primary fs-5"></strong>
                            </div>
                        </div>

                        <!-- Cảnh báo bảo mật Bcrypt chuẩn OWASP -->
                        <div class="alert alert-info py-2 px-3 small mb-3 border-0 bg-info-subtle text-dark">
                            <i class="bi bi-shield-lock-fill text-primary me-1"></i>
                            <strong>Lưu ý bảo mật:</strong> Mật khẩu người dùng được băm mã hóa một chiều (Bcrypt) nên không thể giải mã ngược lại mật khẩu cũ. Bạn hãy tạo Passcode mới bên dưới và bàn giao cho người dùng.
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-bold mb-0">Mật khẩu mới / Passcode <span class="text-danger">*</span></label>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="generatePasscode('pin')" title="Tạo mã PIN 6 số ngẫu nhiên">
                                        <i class="bi bi-dice-6 me-1"></i>PIN 6 số
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="generatePasscode('easy')" title="Tạo mật khẩu dễ nhớ">
                                        <i class="bi bi-magic me-1"></i>Passcode Salon
                                    </button>
                                </div>
                            </div>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-lock-fill text-muted"></i></span>
                                <input type="text" name="new_password" id="new_reset_password" class="form-control fw-bold font-monospace fs-5 text-primary" placeholder="Nhập hoặc tạo mã passcode..." required autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary" id="btnToggleResetPwd" onclick="toggleResetPwdVisibility()" title="Ẩn/Hiện mật khẩu">
                                    <i class="bi bi-eye-slash" id="toggleResetPwdIcon"></i>
                                </button>
                                <button type="button" class="btn btn-outline-primary" id="btnCopyResetPwd" onclick="copyResetPasscode()" title="Sao chép Passcode">
                                    <i class="bi bi-clipboard me-1"></i><span id="copyResetBtnText">Sao chép</span>
                                </button>
                            </div>
                            <div class="form-text text-muted small mt-1">
                                <i class="bi bi-info-circle me-1"></i>Độ dài tối thiểu từ 3 ký tự trở lên. Bấm nút <strong>"PIN 6 số"</strong> hoặc <strong>"Passcode Salon"</strong> để tự động sinh mã ngẫu nhiên và copy gửi cho người dùng.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-warning fw-bold px-4 shadow-sm">
                            <i class="bi bi-shield-check me-1"></i> Xác Nhận Đổi Mật Khẩu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- MODAL MA TRẬN PHÂN QUYỀN RBAC (RBAC PERMISSION MATRIX) -->
    <!-- ========================================================================= -->
    <div class="modal fade" id="rbacMatrixModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-diagram-3-fill me-2 text-warning"></i>Bảng Ma Trận Phân Quyền Vai Trò (RBAC)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped rbac-table mb-0 text-center">
                            <thead class="table-dark">
                                <tr>
                                    <th class="text-start">Chức Năng Hệ Thống</th>
                                    <th>Super Admin</th>
                                    <th>Quản Lý (Manager)</th>
                                    <th>Lễ Tân (Reception)</th>
                                    <th>Thợ (Staff)</th>
                                    <th>Khách Hàng</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="text-start fw-semibold">Quản lý Dịch vụ & Giá</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-muted">Chỉ xem</span></td>
                                    <td><span class="text-muted">Chỉ xem</span></td>
                                    <td><span class="text-muted">Chỉ xem</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Đặt Lịch & Walk-in tại quầy</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5" title="Đặt online"></i></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Duyệt / Đổi thợ / Audit Log</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-muted">Xem lịch mình</span></td>
                                    <td><span class="text-muted">Xem đơn mình</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Nhân Sự & Ca Trực (Shifts)</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-muted">Chỉ xem</span></td>
                                    <td><span class="text-muted">Xem ca mình</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">CRM Khách Hàng & Blacklist</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Quản trị Tài khoản & Phân quyền</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-muted">Chỉ tạo thợ/lễ tân</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Duyệt / Ẩn Đánh giá sao</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-muted">Chỉ xem</span></td>
                                    <td><span class="text-muted">Xem review mình</span></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5" title="Gửi đánh giá"></i></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Thống kê Doanh thu & Báo cáo</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                </tr>
                                <tr>
                                    <td class="text-start fw-semibold">Cấu hình Giờ mở cửa & Thương hiệu</td>
                                    <td><i class="bi bi-check-circle-fill text-success fs-5"></i></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                    <td><span class="text-danger">❌</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Realtime Notifications Chime JS (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

    <script>
        function toggleStaffSelect(mode) {
            const roleSelect = document.getElementById(mode === 'new' ? 'new_role_select' : 'edit_role');
            const group = document.getElementById(mode === 'new' ? 'new_staff_link_group' : 'edit_staff_link_group');
            if (roleSelect.value === 'staff') {
                group.style.display = 'block';
            } else {
                group.style.display = 'none';
            }
        }

        function openEditUserModal(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_full_name').value = user.full_name || '';
            document.getElementById('edit_phone').value = user.phone || '';
            document.getElementById('edit_email').value = user.email || '';
            document.getElementById('edit_role').value = user.role || 'staff';
            document.getElementById('edit_staff_id').value = user.staff_id || '';
            document.getElementById('edit_status').value = user.status;

            toggleStaffSelect('edit');
            new bootstrap.Modal(document.getElementById('editUserModal')).show();
        }

        function openResetPwdModal(userId, username) {
            document.getElementById('reset_user_id').value = userId;
            document.getElementById('reset_username_text').textContent = '@' + username;
            const input = document.getElementById('new_reset_password');
            if (input) {
                input.value = '';
                input.type = 'text'; // Mặc định mở ra luôn ở chế độ text để Admin nhìn thấy rõ passcode
            }
            const icon = document.getElementById('toggleResetPwdIcon');
            if (icon) icon.className = 'bi bi-eye-slash';
            new bootstrap.Modal(document.getElementById('resetPwdModal')).show();
        }

        function toggleResetPwdVisibility() {
            const input = document.getElementById('new_reset_password');
            const icon = document.getElementById('toggleResetPwdIcon');
            if (!input || !icon) return;
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'bi bi-eye';
            }
        }

        function generatePasscode(type) {
            const input = document.getElementById('new_reset_password');
            if (!input) return;
            let code = '';
            if (type === 'pin') {
                // Sinh mã PIN 6 chữ số ngẫu nhiên
                code = Math.floor(100000 + Math.random() * 900000).toString();
            } else {
                // Sinh passcode Salon dễ nhớ kèm số ngẫu nhiên
                const rand4 = Math.floor(1000 + Math.random() * 9000);
                code = 'Salon@' + rand4;
            }
            input.value = code;
            input.type = 'text'; // Luôn show passcode khi vừa tạo
            const icon = document.getElementById('toggleResetPwdIcon');
            if (icon) icon.className = 'bi bi-eye-slash';
            input.focus();
            input.select();
        }

        function copyResetPasscode() {
            const input = document.getElementById('new_reset_password');
            if (!input || !input.value.trim()) {
                alert('Vui lòng nhập hoặc bấm tạo mã passcode trước khi sao chép!');
                return;
            }
            const val = input.value.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(() => {
                    updateCopyBtnSuccess();
                }).catch(() => {
                    fallbackCopy(val);
                });
            } else {
                fallbackCopy(val);
            }
        }

        function fallbackCopy(text) {
            const input = document.getElementById('new_reset_password');
            input.select();
            document.execCommand('copy');
            updateCopyBtnSuccess();
        }

        function toggleAddUserPassword() {
            const input = document.getElementById('new_user_password');
            const icon = document.getElementById('toggleAddUserPwdIcon');
            if (!input || !icon) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
        }

        function updateCopyBtnSuccess() {
            const btnText = document.getElementById('copyResetBtnText');
            if (!btnText) return;
            const original = btnText.textContent;
            btnText.textContent = 'Đã chép!';
            setTimeout(() => {
                btnText.textContent = original;
            }, 2000);
        }
    </script>
</body>
</html>
