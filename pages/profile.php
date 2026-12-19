<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name = get_salon_name($pdo);

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$message = '';
$message_type = 'success';
$active_tab = $_GET['tab'] ?? 'profile';

// =========================================================================
// XỬ LÝ CẬP NHẬT HỒ SƠ & ĐỔI MẬT KHẨU (POST) (F5.2)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. CẬP NHẬT THÔNG TIN CÁ NHÂN (F5.2)
    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone     = trim($_POST['phone'] ?? '');
        $email     = trim($_POST['email'] ?? '');

        if (empty($full_name) || empty($phone)) {
            $message = 'Vui lòng nhập đầy đủ Họ tên và Số điện thoại.';
            $message_type = 'danger';
        } elseif (!preg_match('/^0[35789][0-9]{8}$/', $phone)) {
            $message = 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09 (VD: 0912345678).';
            $message_type = 'danger';
        } else {
            try {
                // Kiểm tra xem số điện thoại có bị trùng với tài khoản khác không
                $chk_phone = $pdo->prepare("SELECT id FROM users WHERE phone = :phone AND id != :uid LIMIT 1");
                $chk_phone->execute([':phone' => $phone, ':uid' => $user_id]);
                if ($chk_phone->fetch()) {
                    $message = "Số điện thoại \"$phone\" đã được dùng bởi một tài khoản khác.";
                    $message_type = 'danger';
                } else {
                    $avatar_path = null;
                    $avatar_err  = '';

                    // Xử lý upload ảnh đại diện (nếu có)
                    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $file_tmp  = $_FILES['avatar']['tmp_name'] ?? '';
                        $file_name = $_FILES['avatar']['name'] ?? '';
                        $ext       = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $allowed   = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

                        if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                            $avatar_err = 'Lỗi khi tải lên file ảnh đại diện.';
                        } elseif (!in_array($ext, $allowed, true)) {
                            $avatar_err = "Từ chối tải lên: File \"" . htmlspecialchars($file_name) . "\" (.$ext) không phải là định dạng ảnh hợp lệ! Chỉ chấp nhận (.jpg, .jpeg, .png, .webp, .gif).";
                        } else {
                            $avatar_dir = __DIR__ . '/../uploads/avatars';
                            if (!is_dir($avatar_dir)) {
                                @mkdir($avatar_dir, 0777, true);
                            }
                            $new_filename = 'avatar_' . $user_id . '_' . time() . '.' . $ext;
                            $destination  = $avatar_dir . '/' . $new_filename;
                            if (move_uploaded_file($file_tmp, $destination)) {
                                $avatar_path = 'uploads/avatars/' . $new_filename;
                            } else {
                                $avatar_err = 'Không thể lưu file ảnh đại diện lên máy chủ.';
                            }
                        }
                    }

                    if (!empty($avatar_err)) {
                        $message = $avatar_err;
                        $message_type = 'danger';
                    } else {
                        $pdo->beginTransaction();
                        if ($avatar_path) {
                            $upd_stmt = $pdo->prepare("
                                UPDATE users 
                                SET full_name = :full_name, phone = :phone, email = :email, avatar = :avatar 
                                WHERE id = :id
                            ");
                            $upd_stmt->execute([
                                ':full_name' => $full_name,
                                ':phone'     => $phone,
                                ':email'     => !empty($email) ? $email : null,
                                ':avatar'    => $avatar_path,
                                ':id'        => $user_id
                            ]);
                        } else {
                            $upd_stmt = $pdo->prepare("
                                UPDATE users 
                                SET full_name = :full_name, phone = :phone, email = :email 
                                WHERE id = :id
                            ");
                            $upd_stmt->execute([
                                ':full_name' => $full_name,
                                ':phone'     => $phone,
                                ':email'     => !empty($email) ? $email : null,
                                ':id'        => $user_id
                            ]);
                        }
                        // Tự động liên kết các đơn vãng lai chưa gắn tài khoản khớp SĐT mới
                        $claim_stmt = $pdo->prepare("UPDATE appointments SET user_id = :uid WHERE user_id IS NULL AND customer_phone = :phone");
                        $claim_stmt->execute([':uid' => $user_id, ':phone' => $phone]);

                        $pdo->commit();

                        // Cập nhật lại Session
                        $_SESSION['full_name'] = $full_name;
                        $_SESSION['phone']     = $phone;
                        $_SESSION['email']     = $email;

                        $message = 'Cập nhật thông tin hồ sơ thành công!';
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = 'Lỗi cập nhật hồ sơ: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 2. ĐỔI MẬT KHẨU (F5.2)
    elseif ($action === 'change_password') {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password     = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');

        if (empty($current_password) || empty($new_password)) {
            $message = 'Vui lòng nhập mật khẩu hiện tại và mật khẩu mới.';
            $message_type = 'danger';
        } elseif (strlen($new_password) < 6) {
            $message = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
            $message_type = 'danger';
        } elseif ($new_password !== $confirm_password) {
            $message = 'Mật khẩu xác nhận không khớp.';
            $message_type = 'danger';
        } else {
            try {
                $pwd_stmt = $pdo->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
                $pwd_stmt->execute([':id' => $user_id]);
                $db_pwd = $pwd_stmt->fetchColumn();

                if ($db_pwd && password_verify($current_password, $db_pwd)) {
                    $new_hashed = password_hash($new_password, PASSWORD_BCRYPT);
                    $upd_pwd = $pdo->prepare("UPDATE users SET password = :p WHERE id = :id");
                    $upd_pwd->execute([':p' => $new_hashed, ':id' => $user_id]);
                    $message = 'Đổi mật khẩu thành công! Hãy ghi nhớ mật khẩu mới của bạn.';
                } else {
                    $message = 'Mật khẩu hiện tại không chính xác.';
                    $message_type = 'danger';
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi đổi mật khẩu.';
                $message_type = 'danger';
            }
        }
    }
}

// =========================================================================
// LẤY DỮ LIỆU PROFILE MỚI NHẤT
// =========================================================================
try {
    $u_stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
    $u_stmt->execute([':id' => $user_id]);
    $current_user = $u_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $current_user = [];
}

$user_phone = $current_user['phone'] ?? '';
$user_name  = $current_user['full_name'] ?? 'Khách hàng';

// =========================================================================
// THỐNG KÊ CHI TIÊU & LỊCH HẸN CỦA KHÁCH HÀNG (F5.3)
// =========================================================================
$total_spent = 0;
$total_appointments = 0;
$completed_appointments = 0;
$cancelled_appointments = 0;
$history_appointments = [];

try {
    // Thống kê tổng (ưu tiên liên kết theo user_id, fallback đơn vãng lai khớp SĐT)
    $stat_stmt = $pdo->prepare("
        SELECT 
            COUNT(id) AS total_count,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_price ELSE 0 END), 0) AS total_spending
        FROM appointments
        WHERE user_id = :uid OR (user_id IS NULL AND :phone <> '' AND customer_phone = :phone_match)
    ");
    $stat_stmt->execute([
        ':uid'         => $user_id,
        ':phone'       => $user_phone,
        ':phone_match' => $user_phone
    ]);
    $stats = $stat_stmt->fetch(PDO::FETCH_ASSOC);

    if ($stats) {
        $total_appointments     = (int)$stats['total_count'];
        $completed_appointments = (int)$stats['completed_count'];
        $cancelled_appointments = (int)$stats['cancelled_count'];
        $total_spent            = (float)$stats['total_spending'];
    }

    // Lấy danh sách lịch hẹn của khách hàng
    $hist_sql = "
        SELECT 
            a.id, a.customer_name, a.customer_phone, a.customer_email,
            a.appointment_date, a.appointment_time, a.status, a.note,
            a.total_price, a.total_duration, a.created_at, a.staff_id,
            st.full_name AS staff_name,
            COALESCE((
                SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                FROM appointment_services aps 
                JOIN services srv ON aps.service_id = srv.id 
                WHERE aps.appointment_id = a.id
            ), s.name, 'Dịch vụ') AS service_names,
            COALESCE((
                SELECT GROUP_CONCAT(aps.service_id SEPARATOR ',')
                FROM appointment_services aps 
                WHERE aps.appointment_id = a.id
            ), CAST(a.service_id AS CHAR)) AS all_service_ids,
            COALESCE((
                SELECT MIN(aps.service_id)
                FROM appointment_services aps
                WHERE aps.appointment_id = a.id
            ), a.service_id) AS primary_service_id,
            r.id AS review_id,
            r.rating AS review_rating
        FROM appointments a
        LEFT JOIN services s ON a.service_id = s.id
        LEFT JOIN staff st ON a.staff_id = st.id
        LEFT JOIN reviews r ON a.id = r.appointment_id
        WHERE a.user_id = :uid OR (a.user_id IS NULL AND :phone <> '' AND a.customer_phone = :phone_match)
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
    ";
    $hist_stmt = $pdo->prepare($hist_sql);
    $hist_stmt->execute([
        ':uid'         => $user_id,
        ':phone'       => $user_phone,
        ':phone_match' => $user_phone
    ]);
    $history_appointments = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $history_appointments = [];
}

// Xác định Hạng Khách Hàng (Loyalty Tier)
if ($total_spent >= 5000000) {
    $tier_badge = '<span class="badge bg-warning text-dark"><i class="bi bi-gem me-1"></i> Thành Viên VIP Diamond</span>';
    $tier_color = 'border-warning';
} elseif ($total_spent >= 1000000) {
    $tier_badge = '<span class="badge bg-info text-dark"><i class="bi bi-star-fill me-1"></i> Khách Hàng Thân Thiết (Gold)</span>';
    $tier_color = 'border-info';
} else {
    $tier_badge = '<span class="badge bg-secondary"><i class="bi bi-person-check me-1"></i> Thành Viên Tiêu Chuẩn</span>';
    $tier_color = 'border-secondary';
}

function getUserAvatarInitial($name) {
    $name = trim($name ?? '');
    if (empty($name)) return 'U';
    if (function_exists('mb_substr')) {
        return function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(mb_substr($name, 0, 1, 'UTF-8'));
    }
    return strtoupper(substr($name, 0, 1));
}

function getStatusBadge($st) {
    return match ($st) {
        'pending'     => '<span class="badge bg-warning text-dark">Chờ duyệt</span>',
        'confirmed'   => '<span class="badge bg-primary">Đã duyệt</span>',
        'in_progress' => '<span class="badge bg-info text-dark">Đang làm</span>',
        'completed'   => '<span class="badge bg-success">Hoàn thành</span>',
        'cancelled'   => '<span class="badge bg-danger">Đã hủy</span>',
        default       => '<span class="badge bg-secondary">' . htmlspecialchars($st) . '</span>'
    };
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ Sơ Cá Nhân & Lịch Sử Đặt Lịch - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">
    <style>
        body {
            background-color: var(--luna-bg);
        }
        .profile-avatar-lg {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: linear-gradient(135deg, #BE8B44, #8E6124);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2.2rem;
            font-weight: 700;
            object-fit: cover;
            border: 4px solid #FFFBF6;
            box-shadow: 0 4px 12px rgba(58, 35, 23, 0.14);
        }
        .stat-box {
            background: #FFFBF6;
            border-radius: 12px;
            padding: 1.25rem;
            box-shadow: 0 2px 10px rgba(58, 35, 23, 0.06);
            border: 1px solid rgba(176, 125, 56, 0.2);
            border-left: 4px solid #B07D38;
        }
        .nav-pills .nav-link {
            font-weight: 600;
            border-radius: 8px;
            padding: 10px 18px;
            color: #4B382D;
        }
        .nav-pills .nav-link.active {
            background-color: #B07D38;
            color: #FFFBF6;
        }
    </style>
</head>

<body>

    <!-- NAVBAR PUBLIC -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'profile';
    require __DIR__ . '/../includes/navbar.php';
    ?>

    <!-- MAIN CONTAINER -->
    <div class="container py-4">

        <!-- THÔNG BÁO FLASH MESSAGE -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi <?= ($message_type === 'success') ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['welcome'])): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <h5 class="fw-bold mb-1">🎉 Chúc mừng bạn đã đăng ký tài khoản thành viên thành công!</h5>
                <p class="mb-0 small">Thông tin của bạn đã được lưu lại để tự động điền khi đặt lịch dịch vụ và tích lũy chi tiêu.</p>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- BANNER THÔNG TIN NGƯỜI DÙNG -->
        <div class="card shadow-sm border-0 mb-4 overflow-hidden">
            <div class="card-body p-4 bg-white">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <?php if (!empty($current_user['avatar']) && file_exists(__DIR__ . '/../' . $current_user['avatar'])): ?>
                            <img src="../<?= htmlspecialchars($current_user['avatar']) ?>" class="profile-avatar-lg" alt="Avatar">
                        <?php else: ?>
                            <div class="profile-avatar-lg">
                                <?= getUserAvatarInitial($user_name) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <h4 class="fw-bold mb-1"><?= htmlspecialchars($user_name) ?></h4>
                            <div class="text-muted small mb-1">
                                <i class="bi bi-telephone-fill me-1 text-primary"></i> <?= htmlspecialchars($user_phone ?: 'Chưa cập nhật SĐT') ?>
                                <span class="mx-2">•</span>
                                <i class="bi bi-envelope-fill me-1 text-info"></i> <?= htmlspecialchars($current_user['email'] ?? 'Chưa cập nhật Email') ?>
                            </div>
                            <div>
                                <?= $tier_badge ?>
                                <span class="badge bg-light text-dark border ms-1">@<?= htmlspecialchars($current_user['username']) ?></span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <a href="booking.php" class="btn btn-success fw-semibold shadow-sm">
                            <i class="bi bi-calendar-plus me-1"></i> Đặt Lịch Hẹn Ngay
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- THỐNG KÊ CHI TIÊU & LỊCH HẸN (F5.3) -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="stat-box" style="border-left-color: #198754;">
                    <div class="text-muted small fw-semibold">Tổng Chi Tiêu Tích Lũy</div>
                    <div class="fs-4 fw-bold text-success mt-1">
                        <?= number_format($total_spent, 0, ',', '.') ?> <small class="fs-6">đ</small>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-box" style="border-left-color: #0d6efd;">
                    <div class="text-muted small fw-semibold">Tổng Lịch Hẹn Đã Đặt</div>
                    <div class="fs-4 fw-bold text-primary mt-1"><?= $total_appointments ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-box" style="border-left-color: #0dcaf0;">
                    <div class="text-muted small fw-semibold">Buổi Hẹn Hoàn Thành</div>
                    <div class="fs-4 fw-bold text-info mt-1"><?= $completed_appointments ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="stat-box" style="border-left-color: #dc3545;">
                    <div class="text-muted small fw-semibold">Lịch Đã Hủy / Bỏ Hẹn</div>
                    <div class="fs-4 fw-bold text-danger mt-1"><?= $cancelled_appointments ?></div>
                </div>
            </div>
        </div>

        <!-- TABS ĐIỀU HƯỚNG: HỒ SƠ vs LỊCH SỬ -->
        <ul class="nav nav-pills mb-4 gap-2">
            <li class="nav-item">
                <button class="nav-link <?= ($active_tab === 'profile') ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabProfile">
                    <i class="bi bi-person-lines-fill me-1"></i> Thông Tin Hồ Sơ & Đổi Mật Khẩu
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link <?= ($active_tab === 'history') ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabHistory">
                    <i class="bi bi-clock-history me-1"></i> Lịch Sử Đặt Lịch & Chi Tiêu (F5.3)
                    <span class="badge bg-light text-dark ms-1"><?= count($history_appointments) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content">

            <!-- TAB 1: THÔNG TIN HỒ SƠ & MẬT KHẨU (F5.2) -->
            <div class="tab-pane fade <?= ($active_tab === 'profile') ? 'show active' : '' ?>" id="tabProfile">
                <div class="row g-4">

                    <!-- Form Đổi Thông Tin Cá Nhân -->
                    <div class="col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-white py-3 border-bottom">
                                <h5 class="fw-bold mb-0 text-dark">
                                    <i class="bi bi-person-gear text-primary me-2"></i>Thay Đổi Thông Tin Cá Nhân
                                </h5>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" action="profile.php" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="update_profile">

                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Tên đăng nhập (Cố định)</label>
                                        <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($current_user['username']) ?>" readonly>
                                    </div>

                                    <div class="mb-3">
                                        <label for="full_name" class="form-label fw-bold">
                                            Họ và tên <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control" id="full_name" name="full_name" 
                                               value="<?= htmlspecialchars($current_user['full_name']) ?>" required>
                                    </div>

                                    <div class="mb-3">
                                        <label for="phone" class="form-label fw-bold">
                                            Số điện thoại liên hệ <span class="text-danger">*</span>
                                        </label>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?= htmlspecialchars($current_user['phone'] ?? '') ?>" 
                                               pattern="0[3|5|7|8|9][0-9]{8}" maxlength="10" minlength="10"
                                               title="Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09"
                                               oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                                    </div>

                                    <div class="mb-3">
                                        <label for="email" class="form-label fw-bold">
                                            Địa chỉ Email
                                        </label>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?= htmlspecialchars($current_user['email'] ?? '') ?>" placeholder="user@example.com">
                                    </div>

                                    <div class="mb-4">
                                        <label for="avatar" class="form-label fw-bold">
                                            Ảnh đại diện mới
                                        </label>
                                        <input type="file" class="form-control" id="avatar" name="avatar" accept="image/*">
                                        <div class="form-text">Hỗ trợ các định dạng: JPG, PNG, WEBP.</div>
                                    </div>

                                    <button type="submit" class="btn btn-primary fw-semibold w-100">
                                        <i class="bi bi-save me-1"></i> Lưu Thông Tin Cá Nhân
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Form Đổi Mật Khẩu -->
                    <div class="col-lg-6">
                        <div class="card shadow-sm border-0 h-100">
                            <div class="card-header bg-white py-3 border-bottom">
                                <h5 class="fw-bold mb-0 text-dark">
                                    <i class="bi bi-key-fill text-warning me-2"></i>Đổi Mật Khẩu Tài Khoản
                                </h5>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" action="profile.php" id="changePasswordForm">
                                    <input type="hidden" name="action" value="change_password">

                                    <div class="mb-3">
                                        <label for="current_password" class="form-label fw-bold">
                                            Mật khẩu hiện tại <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="current_password" name="current_password" 
                                                   placeholder="Nhập mật khẩu đang dùng" required>
                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="current_password" aria-label="Hiện/ẩn mật khẩu hiện tại" title="Hiện/ẩn mật khẩu">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="new_password" class="form-label fw-bold">
                                            Mật khẩu mới <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="new_password" name="new_password" 
                                                   placeholder="Tối thiểu 6 ký tự" required>
                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="new_password" aria-label="Hiện/ẩn mật khẩu mới" title="Hiện/ẩn mật khẩu">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label for="confirm_password" class="form-label fw-bold">
                                            Xác nhận mật khẩu mới <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group">
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                                   placeholder="Nhập lại mật khẩu mới" required>
                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="confirm_password" aria-label="Hiện/ẩn mật khẩu xác nhận" title="Hiện/ẩn mật khẩu">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div id="changePasswordClientError" class="alert alert-danger py-2 px-3 small d-none mb-3" role="alert"></div>

                                    <button type="button" id="openConfirmPwdModalBtn" class="btn btn-warning fw-semibold text-dark w-100">
                                        <i class="bi bi-shield-lock me-1"></i> Xác Nhận Đổi Mật Khẩu
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- TAB 2: LỊCH SỬ ĐẶT LỊCH CÁ NHÂN (F5.3) -->
            <div class="tab-pane fade <?= ($active_tab === 'history') ? 'show active' : '' ?>" id="tabHistory">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h5 class="fw-bold mb-0 text-dark">
                            <i class="bi bi-clock-history text-primary me-2"></i>Tất Cả Lịch Hẹn Đã Thực Hiện
                        </h5>
                        <a href="booking.php" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-plus-circle me-1"></i> Đặt lịch mới
                        </a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Mã Đơn</th>
                                        <th>Dịch Vụ Làm Đẹp</th>
                                        <th>Chuyên Viên (Thợ)</th>
                                        <th>Ngày & Giờ Hẹn</th>
                                        <th>Tổng Chi Phí</th>
                                        <th>Trạng Thái</th>
                                        <th class="text-center" style="width: 170px;">Thao Tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($history_appointments)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-5 text-muted">
                                                <i class="bi bi-calendar-x fs-2 d-block mb-2 text-secondary"></i>
                                                Bạn chưa có lịch hẹn nào tại Salon. Hãy đặt lịch làm đẹp ngay hôm nay!
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($history_appointments as $h): ?>
                                            <tr>
                                                <td class="fw-bold text-primary">#<?= $h['id'] ?></td>
                                                <td>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($h['service_names']) ?></div>
                                                    <div class="small text-muted"><i class="bi bi-clock me-1"></i><?= $h['total_duration'] ?> phút</div>
                                                </td>
                                                <td>
                                                    <?php if (!empty($h['staff_name'])): ?>
                                                        <span class="badge bg-light text-dark border">
                                                            <i class="bi bi-person-check text-primary me-1"></i><?= htmlspecialchars($h['staff_name']) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted small">Tự động sắp xếp</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="fw-bold"><?= date('d/m/Y', strtotime($h['appointment_date'])) ?></div>
                                                    <div class="small text-muted"><?= substr($h['appointment_time'], 0, 5) ?></div>
                                                </td>
                                                <td class="fw-bold text-success">
                                                    <?= number_format((float)$h['total_price'], 0, ',', '.') ?> đ
                                                </td>
                                                <td>
                                                    <?= getStatusBadge($h['status']) ?>
                                                </td>
                                                <td class="text-center">
                                                    <div class="d-flex justify-content-center gap-1">
                                                        <!-- Nút Đặt lại (Re-booking - F2.7) -->
                                                        <?php
                                                        $rebook_srv = !empty($h['all_service_ids']) ? $h['all_service_ids'] : $h['primary_service_id'];
                                                        $rebook_url = "booking.php?service_ids=" . urlencode($rebook_srv) . (!empty($h['staff_id']) ? "&staff_id=" . (int)$h['staff_id'] : "");
                                                        ?>
                                                        <a href="<?= $rebook_url ?>" 
                                                           class="btn btn-outline-primary btn-sm" title="Đặt lại toàn bộ dịch vụ và thợ quen này">
                                                            <i class="bi bi-arrow-repeat"></i> Đặt lại
                                                        </a>

                                                        <!-- Nút Đánh giá (F6.1) -->
                                                        <?php if ($h['status'] === 'completed'): ?>
                                                            <?php
                                                            $review_target_url = "my_appointments.php?open_review=" . (int)$h['id']
                                                                . "#appointment-card-" . (int)$h['id'];
                                                            ?>
                                                            <?php if (!empty($h['review_id'])): ?>
                                                                <a href="<?= $review_target_url ?>"
                                                                   class="badge bg-warning-subtle text-warning border border-warning text-decoration-none d-inline-flex align-items-center" title="Bạn đã đánh giá <?= $h['review_rating'] ?> sao (Bấm để xem hoặc sửa)">
                                                                    ⭐ <?= $h['review_rating'] ?>
                                                                </a>
                                                            <?php else: ?>
                                                                <a href="<?= $review_target_url ?>"
                                                                   class="btn btn-warning btn-sm text-dark" title="Đánh giá dịch vụ">
                                                                    ⭐ Đánh giá
                                                                </a>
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
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- MODAL CẢNH BÁO XÁC NHẬN ĐỔI MẬT KHẨU (CĂN GIỮA MÀN HÌNH) -->
    <div class="modal fade" id="confirmChangePasswordModal" tabindex="-1" aria-labelledby="confirmChangePasswordModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold" id="confirmChangePasswordModalLabel">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>Cảnh Báo Cập Nhật Mật Khẩu
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <div class="mb-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning" style="width: 64px; height: 64px;">
                            <i class="bi bi-shield-exclamation fs-1"></i>
                        </span>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Bạn có muốn cập nhật mật khẩu này không?</h5>
                    <p class="text-muted small mb-0">
                        Sau khi xác nhận, mật khẩu cũ sẽ không còn hiệu lực. Vui lòng chắc chắn bạn đã kiểm tra kỹ và ghi nhớ mật khẩu mới trước khi tiếp tục.
                    </p>
                </div>
                <div class="modal-footer justify-content-center border-top-0 pb-4 pt-0 gap-2">
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Hủy bỏ
                    </button>
                    <button type="button" id="confirmSubmitPasswordBtn" class="btn btn-warning fw-bold text-dark px-4">
                        <i class="bi bi-check2-circle me-1"></i>Đồng Ý Cập Nhật
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- FOOTER -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Bật/tắt hiện mật khẩu
        document.querySelectorAll('.toggle-pwd-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = document.getElementById(btn.getAttribute('data-target'));
                const icon = btn.querySelector('i');
                if (!input || !icon) return;
                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
            });
        });

        // Popup Warning xác nhận đổi mật khẩu ở giữa màn hình
        (function () {
            const form = document.getElementById('changePasswordForm');
            const openBtn = document.getElementById('openConfirmPwdModalBtn');
            const confirmBtn = document.getElementById('confirmSubmitPasswordBtn');
            const modalEl = document.getElementById('confirmChangePasswordModal');
            const errBox = document.getElementById('changePasswordClientError');
            if (!form || !openBtn || !confirmBtn || !modalEl) return;

            const modal = new bootstrap.Modal(modalEl);

            function showClientError(msg) {
                if (!errBox) return;
                errBox.textContent = msg;
                errBox.classList.remove('d-none');
            }

            openBtn.addEventListener('click', function () {
                if (errBox) errBox.classList.add('d-none');
                if (!form.reportValidity()) return;

                const curPwd = document.getElementById('current_password').value.trim();
                const newPwd = document.getElementById('new_password').value.trim();
                const cfmPwd = document.getElementById('confirm_password').value.trim();

                if (newPwd.length < 6) {
                    showClientError('Mật khẩu mới phải có ít nhất 6 ký tự.');
                    return;
                }
                if (newPwd !== cfmPwd) {
                    showClientError('Mật khẩu xác nhận không khớp với mật khẩu mới.');
                    return;
                }
                if (curPwd === newPwd) {
                    showClientError('Mật khẩu mới không nên trùng với mật khẩu hiện tại.');
                    return;
                }
                modal.show();
            });

            confirmBtn.addEventListener('click', function () {
                modal.hide();
                form.submit();
            });
        })();
    </script>

</body>
</html>
