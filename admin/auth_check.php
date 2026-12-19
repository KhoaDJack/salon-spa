<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../pages/login.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';

// Luôn đồng bộ role & trạng thái thực tế từ CSDL để chống lệch Session
try {
    $auth_stmt = $pdo->prepare("SELECT role, status, full_name, staff_id FROM users WHERE id = :id LIMIT 1");
    $auth_stmt->execute([':id' => (int)$_SESSION['user_id']]);
    $auth_user = $auth_stmt->fetch();

    if (!$auth_user || (isset($auth_user['status']) && (int)$auth_user['status'] === 0)) {
        session_destroy();
        header('Location: ../pages/login.php');
        exit;
    }

    $_SESSION['role']      = $auth_user['role'];
    $_SESSION['full_name'] = $auth_user['full_name'] ?: ($_SESSION['full_name'] ?? '');
    $_SESSION['staff_id']  = $auth_user['staff_id'];
} catch (PDOException $e) {
    error_log($e->getMessage());
}

// Nếu tài khoản là khách hàng (customer), chuyển hướng về trang cá nhân khách
if (($_SESSION['role'] ?? '') === 'customer') {
    header('Location: ../pages/profile.php');
    exit;
}

// Nếu tài khoản là nhân viên (staff), BẮT BUỘC chặn và chuyển hướng về cổng làm việc của nhân viên
if (($_SESSION['role'] ?? '') === 'staff') {
    $_SESSION['staff_access_denied_msg'] = '⛔ Truy cập bị từ chối: Tài khoản Nhân viên không có quyền truy cập trang Quản trị hoặc tải xuất file báo cáo của Admin!';
    header('Location: ../staff/index.php');
    exit;
}

// Chỉ cho phép các vai trò quản trị nội bộ (admin, manager, receptionist) vào khu vực /admin/
if (!in_array($_SESSION['role'] ?? '', ['admin', 'manager', 'receptionist'], true)) {
    header('Location: ../pages/login.php');
    exit;
}

$cfg_salon_name = get_salon_name($pdo);

// Helper kiểm tra quyền truy cập theo vai trò (F5.6 RBAC)
if (!function_exists('check_admin_permission')) {
    function check_admin_permission($allowed_roles = ['admin']) {
        $current_role = $_SESSION['role'] ?? '';
        if (!in_array($current_role, $allowed_roles, true)) {
            http_response_code(403);
            ?>
            <!DOCTYPE html>
            <html lang="vi">
            <head>
                <meta charset="UTF-8">
                <title>403 - Giới hạn quyền truy cập</title>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            </head>
            <body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 80vh;">
                <div class="card shadow-sm p-4 text-center border-0" style="max-width: 480px;">
                    <div style="font-size: 3rem;">⛔</div>
                    <h4 class="text-danger fw-bold mt-2">Truy cập bị từ chối</h4>
                    <p class="text-muted">
                        Tài khoản của bạn với vai trò <strong><?= htmlspecialchars($current_role) ?></strong> không có đặc quyền truy cập trang quản trị này.
                    </p>
                    <div>
                        <a href="index.php" class="btn btn-primary">Về Trang Điều Hành</a>
                    </div>
                </div>
            </body>
            </html>
            <?php
            exit;
        }
    }
}
