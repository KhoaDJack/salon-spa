<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name = get_salon_name($pdo);

// Nếu đã đăng nhập rồi thì chuyển hướng
if (isset($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'customer') {
        header('Location: profile.php');
    } elseif (($_SESSION['role'] ?? '') === 'staff') {
        header('Location: ../staff/index.php');
    } else {
        header('Location: ../admin/index.php');
    }
    exit;
}

$error_msg = '';
$success_msg = '';

$full_name = '';
$phone     = '';
$email     = '';
$username  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name        = trim($_POST['full_name'] ?? '');
    $phone            = trim($_POST['phone'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $username         = trim($_POST['username'] ?? '');
    $password         = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    // VALIDATION
    if (empty($full_name) || empty($phone) || empty($username) || empty($password)) {
        $error_msg = 'Vui lòng điền đầy đủ Họ tên, Số điện thoại, Tên đăng nhập và Mật khẩu.';
    } elseif (!preg_match('/^0[35789][0-9]{8}$/', $phone)) {
        $error_msg = 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09 (VD: 0912345678).';
    } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Địa chỉ Email không đúng định dạng.';
    } elseif (strlen($username) < 3 || strlen($username) > 30) {
        $error_msg = 'Tên đăng nhập phải có từ 3 đến 30 ký tự.';
    } elseif (strlen($password) < 6) {
        $error_msg = 'Mật khẩu phải có tối thiểu 6 ký tự.';
    } elseif ($password !== $confirm_password) {
        $error_msg = 'Mật khẩu xác nhận không khớp. Vui lòng nhập lại.';
    } else {
        try {
            // 1. Kiểm tra username đã tồn tại chưa
            $check_stmt = $pdo->prepare("SELECT id FROM users WHERE username = :uname LIMIT 1");
            $check_stmt->execute([':uname' => $username]);
            if ($check_stmt->fetch()) {
                $error_msg = "Tên đăng nhập \"$username\" đã được sử dụng. Vui lòng chọn tên khác.";
            } else {
                // 2. Kiểm tra số điện thoại có thuộc hồ sơ Nhân viên / Chuyên viên nội bộ của Salon không
                $check_staff_phone = $pdo->prepare("SELECT id, full_name FROM staff WHERE phone = :phone LIMIT 1");
                $check_staff_phone->execute([':phone' => $phone]);
                $staff_match = $check_staff_phone->fetch();

                // 3. Kiểm tra số điện thoại đã đăng ký tài khoản chưa
                $check_phone = $pdo->prepare("SELECT id, role FROM users WHERE phone = :phone LIMIT 1");
                $check_phone->execute([':phone' => $phone]);
                $user_match = $check_phone->fetch();

                if ($staff_match || ($user_match && in_array($user_match['role'], ['admin', 'manager', 'receptionist', 'staff'], true))) {
                    $error_msg = "Số điện thoại \"$phone\" thuộc hồ sơ Nhân sự nội bộ của Salon. Tài khoản Chuyên viên/Nhân viên do Quản trị viên cấp trực tiếp — vui lòng chuyển sang trang Đăng nhập hoặc liên hệ Quản lý!";
                } elseif ($user_match) {
                    $error_msg = "Số điện thoại \"$phone\" đã được đăng ký tài khoản Khách hàng. Bạn có thể đăng nhập ngay hoặc liên hệ Hotline nếu quên mật khẩu.";
                } else {
                    // Tiến hành tạo tài khoản khách hàng
                    $pdo->beginTransaction();
                    $hashed_pwd = password_hash($password, PASSWORD_BCRYPT);
                    $ins_stmt = $pdo->prepare("
                        INSERT INTO users (username, password, full_name, email, phone, role, status)
                        VALUES (:uname, :pwd, :name, :email, :phone, 'customer', 1)
                    ");
                    $ins_stmt->execute([
                        ':uname' => $username,
                        ':pwd'   => $hashed_pwd,
                        ':name'  => $full_name,
                        ':email' => !empty($email) ? $email : null,
                        ':phone' => $phone
                    ]);
                    $new_user_id = (int)$pdo->lastInsertId();

                    // Tự động liên kết các lịch hẹn vãng lai cũ cùng SĐT về tài khoản mới
                    $claim_stmt = $pdo->prepare("UPDATE appointments SET user_id = :uid WHERE user_id IS NULL AND customer_phone = :phone");
                    $claim_stmt->execute([':uid' => $new_user_id, ':phone' => $phone]);

                    $pdo->commit();

                    // Tự động lưu Session đăng nhập cho khách hàng (F5.1)
                    $_SESSION['user_id']   = (int)$new_user_id;
                    $_SESSION['username']  = $username;
                    $_SESSION['full_name'] = $full_name;
                    $_SESSION['phone']     = $phone;
                    $_SESSION['email']     = $email;
                    $_SESSION['role']      = 'customer';
                    $_SESSION['staff_id']  = null;

                    header('Location: profile.php?welcome=1');
                    exit;
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            $error_msg = 'Có lỗi xảy ra trong quá trình đăng ký. Vui lòng thử lại sau.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký tài khoản - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #FAF3EB 0%, #F2E2D4 100%);
            min-height: 100vh;
        }
        .register-card {
            border: 1px solid rgba(176, 125, 56, 0.24);
            border-radius: 18px;
            box-shadow: 0 14px 36px rgba(58, 35, 23, 0.1);
            overflow: hidden;
            background-color: #FFFBF6;
        }
        .register-header {
            background: linear-gradient(135deg, #3A2317 0%, #8E6124 100%);
            color: #FFF7EC;
            padding: 2rem 2rem 1.6rem;
            text-align: center;
            border-bottom: 2px solid #E4C07A;
        }
        .register-header h3 {
            color: #FFF7EC;
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'register';
    require __DIR__ . '/../includes/navbar.php';
    ?>

    <!-- REGISTER SECTION -->
    <section class="py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-7 col-lg-6">
                    <div class="card register-card">
                        
                        <div class="register-header">
                            <span class="badge bg-white text-primary fw-bold px-3 py-1 rounded-pill mb-2 shadow-sm">
                                <i class="bi bi-people-fill me-1"></i> DÀNH CHO KHÁCH HÀNG
                            </span>
                            <div style="font-size: 2.4rem;">✨</div>
                            <h3 class="fw-bold mt-1 mb-1">Đăng Ký Tài Khoản Khách Hàng</h3>
                            <p class="mb-0 text-white-50 small">
                                Quản lý lịch hẹn, theo dõi tích lũy chi tiêu và nhận ưu đãi độc quyền
                            </p>
                        </div>

                        <div class="card-body p-4 p-md-5">

                            <div class="alert alert-info border-0 bg-info bg-opacity-10 text-dark small py-2 px-3 mb-4 rounded-3">
                                <i class="bi bi-info-circle-fill text-info me-1"></i>
                                <strong>Lưu ý:</strong> Trang này dành cho <strong>Khách hàng</strong> tạo tài khoản đặt lịch. Nếu bạn là <strong>Nhân viên / Thợ làm tóc</strong> của Salon, tài khoản làm việc do Quản lý cấp trực tiếp tại mục Nhân sự.
                            </div>

                            <!-- Báo lỗi nếu có -->
                            <?php if (!empty($error_msg)): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                    <?= htmlspecialchars($error_msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="register.php">

                                <!-- Họ và tên -->
                                <div class="mb-3">
                                    <label for="full_name" class="form-label fw-bold">
                                        Họ và tên <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                                        <input type="text" class="form-control" id="full_name" name="full_name" 
                                               placeholder="ví dụ: Nguyễn Văn An" value="<?= htmlspecialchars($full_name) ?>" required>
                                    </div>
                                </div>

                                <!-- Số điện thoại -->
                                <div class="mb-3">
                                    <label for="phone" class="form-label fw-bold">
                                        Số điện thoại <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-telephone"></i></span>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               placeholder="ví dụ: 0912345678" value="<?= htmlspecialchars($phone) ?>" 
                                               pattern="0[3|5|7|8|9][0-9]{8}" maxlength="10" minlength="10"
                                               title="Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09 (VD: 0912345678)"
                                               oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                                    </div>
                                    <div class="form-text">Nhập đúng 10 chữ số (VD: 0912345678) dùng để tra cứu lịch hẹn và nhận thông báo.</div>
                                </div>

                                <!-- Email -->
                                <div class="mb-3">
                                    <label for="email" class="form-label fw-bold">
                                        Địa chỉ Email <span class="text-muted fw-normal">(Không bắt buộc)</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               placeholder="nguyenvanan@example.com" value="<?= htmlspecialchars($email) ?>">
                                    </div>
                                </div>

                                <!-- Username -->
                                <div class="mb-3">
                                    <label for="username" class="form-label fw-bold">
                                        Tên đăng nhập <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-person-badge"></i></span>
                                        <input type="text" class="form-control" id="username" name="username" 
                                               placeholder="Tên đăng nhập viết liền không dấu" value="<?= htmlspecialchars($username) ?>" required>
                                    </div>
                                </div>

                                <!-- Password & Confirm -->
                                <div class="row g-2 mb-4">
                                    <div class="col-md-6 col-12">
                                        <label for="password" class="form-label fw-bold">
                                            Mật khẩu <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                                            <input type="password" class="form-control" id="password" name="password" 
                                                   placeholder="Tối thiểu 6 ký tự" required>
                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="password" aria-label="Hiện/ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-12">
                                        <label for="confirm_password" class="form-label fw-bold">
                                            Xác nhận mật khẩu <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="bi bi-shield-check"></i></span>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                                   placeholder="Nhập lại mật khẩu" required>
                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="confirm_password" aria-label="Hiện/ẩn mật khẩu xác nhận" title="Hiện/ẩn mật khẩu xác nhận">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary w-100 btn-lg fw-semibold shadow-sm">
                                    <i class="bi bi-person-check-fill me-2"></i>Hoàn Tất Đăng Ký
                                </button>

                                <div class="text-center mt-4 text-muted small">
                                    Đã có tài khoản thành viên? 
                                    <a href="login.php" class="fw-bold text-decoration-none text-primary">Đăng nhập ngay</a>
                                </div>

                            </form>

                        </div>

                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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
    </script>

</body>
</html>
