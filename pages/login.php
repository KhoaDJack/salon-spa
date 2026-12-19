<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name = get_salon_name($pdo);

// Nếu đã đăng nhập rồi thì chuyển hướng theo vai trò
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
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error_msg = 'Vui lòng nhập tên đăng nhập (hoặc SĐT/Email) và mật khẩu.';
    } else {
        try {
            // Cho phép đăng nhập bằng Username, Số điện thoại hoặc Email
            $stmt = $pdo->prepare("
                SELECT * FROM users 
                WHERE (username = :u OR phone = :u OR email = :u) 
                LIMIT 1
            ");
            $stmt->execute([':u' => $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Kiểm tra trạng thái tài khoản (F5.5 / F5.6)
                if (isset($user['status']) && (int)$user['status'] === 0) {
                    $error_msg = 'Tài khoản của bạn hiện đang bị khóa hoặc tạm ngưng. Vui lòng liên hệ quản trị viên Salon!';
                } else {
                    // Đăng nhập thành công -> Thiết lập Session
                    $_SESSION['user_id']   = (int)$user['id'];
                    $_SESSION['username']  = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['phone']     = $user['phone'] ?? '';
                    $_SESSION['email']     = $user['email'] ?? '';
                    $_SESSION['role']      = $user['role'];
                    $_SESSION['staff_id']  = $user['staff_id'];

                    // Phân luồng chuyển hướng theo vai trò (RBAC F5.6)
                    if ($user['role'] === 'customer') {
                        header('Location: profile.php');
                    } elseif ($user['role'] === 'staff') {
                        header('Location: ../staff/index.php');
                    } else {
                        header('Location: ../admin/index.php');
                    }
                    exit;
                }
            } else {
                $error_msg = 'Thông tin đăng nhập hoặc mật khẩu không chính xác.';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error_msg = 'Có lỗi xảy ra khi kết nối máy chủ. Vui lòng thử lại sau.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - <?= htmlspecialchars($cfg_salon_name) ?></title>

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
        .login-card {
            border: 1px solid rgba(176, 125, 56, 0.24);
            border-radius: 18px;
            box-shadow: 0 14px 36px rgba(58, 35, 23, 0.1);
            overflow: hidden;
            background-color: #FFFBF6;
        }
        .login-header {
            background: linear-gradient(135deg, #3A2317, #24150E);
            color: #FFF7EC;
            padding: 2rem 2rem 1.6rem;
            text-align: center;
            border-bottom: 2px solid #B07D38;
        }
        .login-header h3 {
            color: #FFF7EC;
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'login';
    require __DIR__ . '/../includes/navbar.php';
    ?>

    <!-- LOGIN SECTION -->
    <section class="py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="card login-card">

                        <div class="login-header">
                            <div style="font-size: 2.8rem;">🔐</div>
                            <h3 class="fw-bold mt-2 mb-1">Đăng Nhập Hệ Thống</h3>
                            <p class="mb-0 text-white-50 small">
                                Dành cho Khách hàng, Chuyên viên và Ban quản trị
                            </p>
                        </div>

                        <div class="card-body p-4 p-md-5">

                            <!-- Báo lỗi nếu có -->
                            <?php if (!empty($error_msg)): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                    <?= htmlspecialchars($error_msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form id="authLoginForm" method="POST" action="login.php">

                                <!-- Username / Phone / Email -->
                                <div class="mb-3">
                                    <label for="username" class="form-label fw-bold">
                                        Tài khoản đăng nhập
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                                        <input
                                            type="text"
                                            class="form-control"
                                            id="username"
                                            name="username"
                                            placeholder="Username, Số điện thoại hoặc Email"
                                            value="<?= htmlspecialchars($username) ?>"
                                            required
                                        >
                                    </div>
                                </div>

                                <!-- Password -->
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label for="password" class="form-label fw-bold mb-0">
                                            Mật khẩu
                                        </label>
                                    </div>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                                        <input
                                            type="password"
                                            class="form-control"
                                            id="password"
                                            name="password"
                                            placeholder="Nhập mật khẩu"
                                            required
                                        >
                                        <button class="btn btn-outline-secondary" type="button" id="toggleLoginPassword" aria-label="Hiện/ẩn mật khẩu" title="Hiện/ẩn mật khẩu">
                                            <i class="bi bi-eye" id="toggleLoginPasswordIcon"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary w-100 btn-lg fw-semibold shadow-sm">
                                    <i class="bi bi-box-arrow-in-right me-2"></i>Đăng Nhập Ngay
                                </button>

                                <div class="text-center mt-3 text-muted small">
                                    Chưa có tài khoản thành viên? 
                                    <a href="register.php" class="fw-bold text-decoration-none text-primary">Đăng ký ngay</a>
                                </div>

                                <!-- Hướng dẫn tài khoản demo -->
                                <div class="mt-4 p-3 bg-light rounded text-center small text-muted border">
                                    <div class="fw-bold text-dark mb-1">🔑 Tài khoản thử nghiệm nhanh:</div>
                                    <div>• <strong>Admin:</strong> <code>admin</code> | MK: <code>123</code></div>
                                    <div>• <strong>Nhân viên:</strong> <code>staff</code> | MK: <code>123</code></div>
                                    <div>• <strong>Khách hàng:</strong> <code>KhoaPC</code> | MK: <code>123456</code></div>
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
        (function () {
            const btn = document.getElementById('toggleLoginPassword');
            const input = document.getElementById('password');
            const icon = document.getElementById('toggleLoginPasswordIcon');
            if (btn && input && icon) {
                btn.addEventListener('click', function () {
                    const isHidden = input.type === 'password';
                    input.type = isHidden ? 'text' : 'password';
                    icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
                });
            }
        })();
    </script>

</body>
</html>
