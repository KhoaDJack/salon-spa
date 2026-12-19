<?php
/**
 * Shared Public Navigation Bar for Luna Beauty & Spa
 * Expected variables (optional):
 *   $nav_prefix  - '' when included from root (index.php), '../' when included from pages/*.php
 *   $active_page - 'home' | 'about' | 'services' | 'staff' | 'booking' | 'appointments' | 'login' | 'register' | 'profile'
 */
$nav_prefix  = $nav_prefix ?? '';
$active_page = $active_page ?? '';

if (!isset($cfg_salon_name) && isset($pdo)) {
    $cfg_salon_name = get_salon_name($pdo);
}
$cfg_salon_name = $cfg_salon_name ?? 'Luna Beauty & Spa';

if (!isset($cfg_logo_src)) {
    $root_dir = dirname(__DIR__);
    $db_logo = isset($pdo) ? get_setting($pdo, 'salon_logo', '') : '';
    if (!empty($db_logo) && file_exists($root_dir . '/' . $db_logo)) {
        $cfg_logo_src = $nav_prefix . $db_logo;
    } else {
        $cfg_logo_src = $nav_prefix . 'images/Bi%E1%BB%83u%20t%C6%B0%E1%BB%A3ng%20Spa%20Sang%20Tr%E1%BB%8Dng%20Ch%E1%BB%AF%20L.png';
    }
}

$pages_base = ($nav_prefix === '') ? 'pages/' : '';
?>
<nav class="navbar navbar-expand-lg navbar-dark luna-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center" href="<?= $nav_prefix ?>index.php">
            <img src="<?= htmlspecialchars($cfg_logo_src) ?>" alt="<?= htmlspecialchars($cfg_salon_name) ?>" class="navbar-logo rounded-circle">
            <span class="brand-name-text"><?= htmlspecialchars($cfg_salon_name) ?></span>
        </a>

        <button
            class="navbar-toggler border-0"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarMenu"
            aria-controls="navbarMenu"
            aria-expanded="false"
            aria-label="Mở menu điều hướng"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarMenu">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'home' ? 'active' : '' ?>" href="<?= $nav_prefix ?>index.php">
                        Trang chủ
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'about' ? 'active' : '' ?>" href="<?= $pages_base ?>about.php">
                        Giới thiệu
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'services' ? 'active' : '' ?>" href="<?= $pages_base ?>services.php">
                        Dịch vụ
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'staff' ? 'active' : '' ?>" href="<?= $pages_base ?>staff.php">
                        Nhân viên
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'booking' ? 'active' : '' ?>" href="<?= $pages_base ?>booking.php">
                        Đặt lịch
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $active_page === 'appointments' ? 'active' : '' ?>" href="<?= $pages_base ?>my_appointments.php">
                        Tra cứu lịch
                    </a>
                </li>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <li class="nav-item dropdown ms-lg-2 mt-2 mt-lg-0">
                        <a class="btn btn-outline-gold btn-sm dropdown-toggle fw-semibold px-3 py-1" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle me-1"></i> <?= htmlspecialchars($_SESSION['full_name'] ?? 'Tài khoản') ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-lg luna-dropdown">
                            <li>
                                <a class="dropdown-item <?= $active_page === 'profile' ? 'active' : '' ?>" href="<?= $pages_base ?>profile.php">
                                    <i class="bi bi-person me-2"></i>Hồ sơ cá nhân & Lịch sử
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?= $pages_base ?>my_appointments.php">
                                    <i class="bi bi-calendar-check me-2"></i>Lịch hẹn của tôi
                                </a>
                            </li>
                            <?php if (($_SESSION['role'] ?? '') === 'staff'): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item fw-semibold text-primary" href="<?= $nav_prefix ?>staff/index.php">
                                        <i class="bi bi-scissors me-2"></i>Bàn Làm Việc Thợ
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="<?= $nav_prefix ?>staff/shifts.php">
                                        <i class="bi bi-clock me-2"></i>Ca Trực Của Tôi
                                    </a>
                                </li>
                            <?php elseif (in_array(($_SESSION['role'] ?? ''), ['admin', 'manager', 'receptionist'], true)): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item fw-semibold text-primary" href="<?= $nav_prefix ?>admin/index.php">
                                        <i class="bi bi-gear me-2"></i>Bảng Quản Trị
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="<?= $pages_base ?>logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                                </a>
                            </li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $active_page === 'login' ? 'active' : '' ?>" href="<?= $pages_base ?>login.php">
                            Đăng nhập
                        </a>
                    </li>
                    <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                        <a class="btn btn-primary btn-sm px-3 fw-semibold" href="<?= $pages_base ?>register.php">
                            Đăng ký
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
