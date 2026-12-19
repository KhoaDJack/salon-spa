<?php
/**
 * Shared Public Footer for Luna Beauty & Spa
 * Luxury multi-column spa footer with Brand/Address/Hotline pill, Services list, Quick Links & Social icon circles.
 */
$nav_prefix = $nav_prefix ?? '';
$pages_base = ($nav_prefix === '') ? 'pages/' : '';
$root_dir   = dirname(__DIR__);

$ft_salon_name    = $cfg_salon_name    ?? (isset($pdo) ? get_salon_name($pdo) : 'Luna Beauty & Spa');
$ft_salon_slogan  = $cfg_salon_slogan  ?? (isset($pdo) ? get_setting($pdo, 'salon_slogan', 'Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn') : 'Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn');
$ft_salon_hotline = $cfg_salon_hotline ?? (isset($pdo) ? get_setting($pdo, 'salon_hotline', '0900 000 000') : '0900 000 000');
$ft_salon_email   = $cfg_salon_email   ?? (isset($pdo) ? get_setting($pdo, 'salon_email', 'salon@example.com') : 'salon@example.com');
$ft_salon_address = $cfg_salon_address ?? (isset($pdo) ? get_setting($pdo, 'salon_address', '123 Đường ABC') : '123 Đường ABC');
$ft_salon_fb      = $cfg_salon_fb      ?? (isset($pdo) ? get_setting($pdo, 'salon_facebook', '') : '');
$ft_salon_zalo    = $cfg_salon_zalo    ?? (isset($pdo) ? get_setting($pdo, 'salon_zalo', '') : '');
$ft_salon_maps    = $cfg_salon_maps    ?? (isset($pdo) ? get_setting($pdo, 'salon_google_maps', '') : '');
$ft_open_time     = $cfg_open_time     ?? (isset($pdo) ? get_setting($pdo, 'open_time', '08:00') : '08:00');
$ft_close_time    = $cfg_close_time    ?? (isset($pdo) ? get_setting($pdo, 'close_time', '21:00') : '21:00');
$ft_closed_days   = $cfg_closed_days   ?? (isset($pdo) ? get_setting($pdo, 'closed_days', 'none') : 'none');

$ft_working_days = $cfg_working_days_label ?? match ($ft_closed_days) {
    'Sunday' => 'Thứ 2 - Thứ 7 (Nghỉ Chủ nhật)',
    'Monday' => 'Thứ 3 - Chủ nhật (Nghỉ Thứ 2)',
    default  => 'Thứ 2 - Chủ nhật'
};

if (isset($cfg_logo_src)) {
    $ft_logo_src = $cfg_logo_src;
} else {
    $db_logo = isset($pdo) ? get_setting($pdo, 'salon_logo', '') : '';
    if (!empty($db_logo) && file_exists($root_dir . '/' . $db_logo)) {
        $ft_logo_src = $nav_prefix . $db_logo;
    } else {
        $ft_logo_src = $nav_prefix . 'images/Bi%E1%BB%83u%20t%C6%B0%E1%BB%A3ng%20Spa%20Sang%20Tr%E1%BB%8Dng%20Ch%E1%BB%AF%20L.png';
    }
}

$ft_hotline_tel = preg_replace('/[^0-9+]/', '', $ft_salon_hotline);
$ft_zalo_href = '';
if (!empty($ft_salon_zalo)) {
    $ft_zalo_href = str_starts_with($ft_salon_zalo, 'http')
        ? $ft_salon_zalo
        : 'https://zalo.me/' . preg_replace('/[^0-9]/', '', $ft_salon_zalo);
}

// Lấy danh sách dịch vụ nổi bật từ DB cho cột DỊCH VỤ
$ft_services = [];
if (isset($pdo)) {
    try {
        $stmt_ft_srv = $pdo->query("SELECT id, name FROM services WHERE status = 1 ORDER BY id ASC LIMIT 6");
        $ft_services = $stmt_ft_srv->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $ft_services = [];
    }
}
?>
<footer class="footer luna-footer">
    <div class="container">
        <div class="row g-4 justify-content-between">

            <!-- CỘT 1: LOGO, THƯƠNG HIỆU, ĐỊA CHỈ & HOTLINE -->
            <div class="col-lg-4 col-md-12">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <img
                        src="<?= htmlspecialchars($ft_logo_src) ?>"
                        alt="<?= htmlspecialchars($ft_salon_name) ?>"
                        class="footer-brand-logo rounded-circle"
                    >
                    <div>
                        <h4 class="footer-brand-title mb-1"><?= htmlspecialchars($ft_salon_name) ?></h4>
                        <p class="footer-slogan mb-0"><?= htmlspecialchars($ft_salon_slogan) ?></p>
                    </div>
                </div>

                <div class="footer-info-block mt-3">
                    <div class="footer-mini-label">ĐỊA CHỈ</div>
                    <p class="footer-address mb-3">
                        <i class="bi bi-geo-alt-fill me-2 text-gold"></i><?= htmlspecialchars($ft_salon_address) ?>
                    </p>

                    <div class="footer-mini-label">HOTLINE ĐẶT LỊCH</div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <a href="tel:<?= htmlspecialchars($ft_hotline_tel) ?>" class="footer-hotline-pill">
                            <i class="bi bi-telephone-fill"></i>
                            <span><?= htmlspecialchars($ft_salon_hotline) ?></span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- CỘT 2: DỊCH VỤ -->
            <div class="col-lg-3 col-md-4 col-sm-6">
                <h5 class="footer-heading">DỊCH VỤ</h5>
                <ul class="footer-link-list">
                    <?php if (!empty($ft_services)): ?>
                        <?php foreach ($ft_services as $fs): ?>
                            <li>
                                <a href="<?= $pages_base ?>booking.php?service_id=<?= (int)$fs['id'] ?>">
                                    <?= htmlspecialchars($fs['name']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li><a href="<?= $pages_base ?>services.php">Cắt tóc & Tạo kiểu</a></li>
                        <li><a href="<?= $pages_base ?>services.php">Gội đầu dưỡng sinh</a></li>
                        <li><a href="<?= $pages_base ?>services.php">Chăm sóc da mặt</a></li>
                        <li><a href="<?= $pages_base ?>services.php">Nhuộm & Phục hồi tóc</a></li>
                        <li><a href="<?= $pages_base ?>services.php">Massage thư giãn</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- CỘT 3: LIÊN KẾT -->
            <div class="col-lg-2 col-md-4 col-sm-6">
                <h5 class="footer-heading">LIÊN KẾT</h5>
                <ul class="footer-link-list">
                    <li><a href="<?= $nav_prefix ?>index.php">Về Trang Chủ</a></li>
                    <li><a href="<?= $pages_base ?>about.php">Giới Thiệu</a></li>
                    <li><a href="<?= $pages_base ?>services.php">Dịch Vụ & Bảng Giá</a></li>
                    <li><a href="<?= $pages_base ?>staff.php">Đội Ngũ Chuyên Viên</a></li>
                    <li><a href="<?= $pages_base ?>booking.php">Đặt Lịch Hẹn</a></li>
                    <li><a href="<?= $pages_base ?>my_appointments.php">Tra Cứu Lịch</a></li>
                </ul>
            </div>

            <!-- CỘT 4: GIỜ LÀM VIỆC & KẾT NỐI -->
            <div class="col-lg-3 col-md-4">
                <h5 class="footer-heading">GIỜ HOẠT ĐỘNG</h5>
                <div class="footer-hours-card mb-3">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-calendar3 text-gold"></i>
                        <span><?= htmlspecialchars($ft_working_days) ?></span>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-clock text-gold"></i>
                        <strong><?= htmlspecialchars($ft_open_time) ?> – <?= htmlspecialchars($ft_close_time) ?></strong>
                    </div>
                    <?php if (!empty($ft_salon_email)): ?>
                        <div class="d-flex align-items-center gap-2 small mt-2 pt-2 border-top border-light border-opacity-10">
                            <i class="bi bi-envelope text-gold"></i>
                            <a href="mailto:<?= htmlspecialchars($ft_salon_email) ?>" class="footer-email-link">
                                <?= htmlspecialchars($ft_salon_email) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($ft_salon_fb) || !empty($ft_zalo_href) || !empty($ft_salon_maps)): ?>
                    <div class="footer-social-wrap mt-3">
                        <span class="footer-social-label">KẾT NỐI VỚI CHÚNG TÔI</span>
                        <div class="d-flex align-items-center gap-2 mt-2">
                            <?php if (!empty($ft_salon_fb)): ?>
                                <a
                                    href="<?= htmlspecialchars($ft_salon_fb) ?>"
                                    target="_blank"
                                    rel="noopener"
                                    class="footer-social-circle social-fb"
                                    title="Facebook <?= htmlspecialchars($ft_salon_name) ?>"
                                    aria-label="Facebook"
                                >
                                    <i class="bi bi-facebook"></i>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($ft_zalo_href)): ?>
                                <a
                                    href="<?= htmlspecialchars($ft_zalo_href) ?>"
                                    target="_blank"
                                    rel="noopener"
                                    class="footer-social-circle social-zalo"
                                    title="Nhắn tin qua Zalo"
                                    aria-label="Zalo"
                                >
                                    <span class="zalo-mark">Zalo</span>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($ft_salon_maps)): ?>
                                <a
                                    href="<?= htmlspecialchars($ft_salon_maps) ?>"
                                    target="_blank"
                                    rel="noopener"
                                    class="footer-social-circle social-maps"
                                    title="Xem bản đồ chỉ đường trên Google Maps"
                                    aria-label="Google Maps"
                                >
                                    <i class="bi bi-geo-alt-fill"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <hr class="footer-divider">

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 footer-bottom-bar">
            <p class="mb-0 small">
                © <span id="currentYear"><?= date('Y') ?></span> <strong><?= htmlspecialchars($ft_salon_name) ?></strong>. All Rights Reserved.
            </p>
            <p class="mb-0 small opacity-75">
                Tận tâm chăm sóc sắc đẹp &amp; thư giãn mỗi ngày
            </p>
        </div>
    </div>
</footer>
