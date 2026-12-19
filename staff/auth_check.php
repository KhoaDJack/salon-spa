<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../pages/login.php');
    exit;
}

// Nếu tài khoản là khách hàng thường, chuyển hướng về hồ sơ khách
if (isset($_SESSION['role']) && $_SESSION['role'] === 'customer') {
    header('Location: ../pages/profile.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';

// Xác định chính xác role & staff_id của nhân viên đang đăng nhập từ DB (Tuyệt đối KHÔNG tự gán về thợ #1 nếu chưa liên kết)
try {
    $u_stmt = $pdo->prepare("SELECT role, staff_id, full_name, status FROM users WHERE id = :id LIMIT 1");
    $u_stmt->execute([':id' => (int)$_SESSION['user_id']]);
    $u_info = $u_stmt->fetch();

    if (!$u_info || (isset($u_info['status']) && (int)$u_info['status'] === 0)) {
        session_destroy();
        header('Location: ../pages/login.php');
        exit;
    }

    $_SESSION['role']      = $u_info['role'];
    $_SESSION['full_name'] = $u_info['full_name'] ?: ($_SESSION['full_name'] ?? 'Chuyên viên');
    $_SESSION['staff_id']  = !empty($u_info['staff_id']) ? (int)$u_info['staff_id'] : 0;
} catch (PDOException $e) {
    error_log($e->getMessage());
    $_SESSION['staff_id'] = !empty($_SESSION['staff_id']) ? (int)$_SESSION['staff_id'] : 0;
}

// Cách ly chặt chẽ theo vai trò:
// - Khách hàng -> về trang hồ sơ khách
if (($_SESSION['role'] ?? '') === 'customer') {
    header('Location: ../pages/profile.php');
    exit;
}
// - Tài khoản Admin / Manager / Receptionist -> nếu chưa Logout thì KHÔNG được vào cổng /staff/, chuyển về /admin/
if (in_array($_SESSION['role'] ?? '', ['admin', 'manager', 'receptionist'], true)) {
    header('Location: ../admin/index.php');
    exit;
}
// - Bất kỳ vai trò lạ nào khác không phải 'staff' -> về trang login
if (($_SESSION['role'] ?? '') !== 'staff') {
    header('Location: ../pages/login.php');
    exit;
}

$my_staff_id = (int)$_SESSION['staff_id'];
$is_unlinked_staff = ($my_staff_id <= 0);
$cfg_salon_name = get_salon_name($pdo);
