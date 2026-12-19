<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name    = get_salon_name($pdo);
$cfg_salon_slogan  = get_setting($pdo, 'salon_slogan', 'Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn');
$cfg_salon_hotline = get_setting($pdo, 'salon_hotline', '0900 000 000');
$cfg_salon_email   = get_setting($pdo, 'salon_email', 'salon@example.com');
$cfg_salon_address = get_setting($pdo, 'salon_address', '123 Đường ABC');
$cfg_open_time     = get_setting($pdo, 'open_time', '08:00');
$cfg_close_time    = get_setting($pdo, 'close_time', '21:00');
$cfg_closed_days   = get_setting($pdo, 'closed_days', 'none');
$cfg_working_days_label = match ($cfg_closed_days) {
    'Sunday' => 'Thứ 2 - Thứ 7 (Nghỉ Chủ nhật)',
    'Monday' => 'Thứ 3 - Chủ nhật (Nghỉ Thứ 2)',
    default  => 'Thứ 2 - Chủ nhật'
};

$cfg_salon_logo   = get_setting($pdo, 'salon_logo', '');
$cfg_salon_banner = get_setting($pdo, 'salon_banner', '');
$cfg_logo_src     = (!empty($cfg_salon_logo) && file_exists(__DIR__ . '/../' . $cfg_salon_logo))
    ? '../' . $cfg_salon_logo
    : '../images/Bi%E1%BB%83u%20t%C6%B0%E1%BB%A3ng%20Spa%20Sang%20Tr%E1%BB%8Dng%20Ch%E1%BB%AF%20L.png';
$cfg_banner_src   = (!empty($cfg_salon_banner) && file_exists(__DIR__ . '/../' . $cfg_salon_banner))
    ? '../' . $cfg_salon_banner
    : '../images/Luna%20Beauty%20%26%20Spa%20Luxury%20Banner.png';

// Lấy thống kê thực tế từ cơ sở dữ liệu
$stat_services = 10;
$stat_staff    = 5;
$stat_bookings = 100;
$stat_rating   = 4.9;

try {
    $c_srv = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE status = 1")->fetchColumn();
    if ($c_srv > 0) $stat_services = $c_srv;

    $c_stf = (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE status = 1")->fetchColumn();
    if ($c_stf > 0) $stat_staff = $c_stf;

    $c_app = (int)$pdo->query("SELECT COUNT(*) FROM appointments")->fetchColumn();
    if ($c_app > 0) $stat_bookings = max($c_app, 100);

    $avg_r = $pdo->query("SELECT ROUND(AVG(rating), 1) FROM reviews WHERE status = 'approved'")->fetchColumn();
    if ($avg_r !== false && $avg_r !== null && (float)$avg_r > 0) {
        $stat_rating = (float)$avg_r;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Giới thiệu về <?= htmlspecialchars($cfg_salon_name) ?> - Câu chuyện thương hiệu, sứ mệnh và không gian chăm sóc sắc đẹp chuyên nghiệp.">
    <title>Giới thiệu - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="icon" type="image/png" href="<?= htmlspecialchars($cfg_logo_src) ?>">

    <!-- CSS chính -->
    <link rel="stylesheet" href="../css/style.css">
</head>

<body>

    <!-- NAVBAR CHUNG -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'about';
    require __DIR__ . '/../includes/navbar.php';
    ?>

    <!-- PAGE HEADER -->
    <section class="page-header text-center">
        <div class="container">
            <span class="luna-kicker">
                <i class="bi bi-flower1 me-1"></i> VỀ CHÚNG TÔI
            </span>
            <h1 class="fw-bold display-5 mt-2 mb-3">
                Câu chuyện <?= htmlspecialchars($cfg_salon_name) ?>
            </h1>
            <p class="text-muted col-lg-7 mx-auto mb-0 fs-6">
                <?= htmlspecialchars($cfg_salon_slogan) ?> — Nơi hội tụ nghệ thuật chăm sóc sắc đẹp tinh tế,
                không gian thư giãn ấm cúng và dịch vụ đặt lịch trực tuyến tiện lợi.
            </p>
        </div>
    </section>

    <!-- CÂU CHUYỆN THƯƠNG HIỆU -->
    <section class="section-padding">
        <div class="container">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-6">
                    <div class="about-visual-frame">
                        <img
                            src="<?= htmlspecialchars($cfg_banner_src) ?>"
                            alt="Không gian <?= htmlspecialchars($cfg_salon_name) ?>"
                            class="img-fluid rounded-4 shadow-sm w-100"
                        >
                        <div class="about-visual-badge">
                            <i class="bi bi-award-fill text-primary me-2"></i>
                            <span>Chăm sóc từ tâm • Chuẩn mực Spa</span>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <p class="luna-kicker mb-2">KHỞI NGUỒN &amp; SỨ MỆNH</p>
                    <h2 class="fw-bold mb-3">
                        Nâng niu vẻ đẹp tự nhiên trong từng khoảnh khắc thư giãn
                    </h2>
                    <p class="text-muted mb-3">
                        Tại <strong><?= htmlspecialchars($cfg_salon_name) ?></strong>, chúng tôi tin rằng làm đẹp không chỉ là thay đổi diện mạo
                        bên ngoài mà còn là hành trình tái tạo năng lượng và nuôi dưỡng sự tự tin từ bên trong.
                    </p>
                    <p class="text-muted mb-4">
                        Mỗi liệu trình cắt tóc, gội đầu dưỡng sinh, chăm sóc da hay massage thư giãn đều được thiết kế
                        cá nhân hóa theo tình trạng tóc và làn da riêng biệt của từng khách hàng, kết hợp sản phẩm an toàn
                        cùng đôi bàn tay tận tâm của đội ngũ chuyên viên giàu kinh nghiệm.
                    </p>

                    <div class="row g-3 mb-4">
                        <div class="col-sm-6">
                            <div class="about-pill-item">
                                <i class="bi bi-check-circle-fill text-primary"></i>
                                <span>Tư vấn 1:1 theo nhu cầu riêng</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-pill-item">
                                <i class="bi bi-check-circle-fill text-primary"></i>
                                <span>Mỹ phẩm &amp; thảo dược chính hãng</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-pill-item">
                                <i class="bi bi-check-circle-fill text-primary"></i>
                                <span>Không gian ấm áp, riêng tư</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="about-pill-item">
                                <i class="bi bi-check-circle-fill text-primary"></i>
                                <span>Đặt lịch nhanh, không chờ đợi</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-3">
                        <a href="booking.php" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-calendar-heart me-1"></i> Đặt lịch trải nghiệm
                        </a>
                        <a href="services.php" class="btn btn-outline-primary px-4 py-2 fw-semibold">
                            Xem bảng giá dịch vụ
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CON SỐ ẤN TƯỢNG -->
    <section class="section-padding bg-light">
        <div class="container">
            <div class="row g-4 text-center">
                <div class="col-6 col-lg-3">
                    <div class="luna-stat-card h-100">
                        <div class="luna-stat-icon"><i class="bi bi-stars"></i></div>
                        <h3 class="fw-bold text-primary mb-1"><?= $stat_services ?>+</h3>
                        <p class="text-muted small mb-0">Dịch vụ chuyên sâu</p>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="luna-stat-card h-100">
                        <div class="luna-stat-icon"><i class="bi bi-people-fill"></i></div>
                        <h3 class="fw-bold text-primary mb-1"><?= $stat_staff ?>+</h3>
                        <p class="text-muted small mb-0">Chuyên viên tận tâm</p>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="luna-stat-card h-100">
                        <div class="luna-stat-icon"><i class="bi bi-heart-fill"></i></div>
                        <h3 class="fw-bold text-primary mb-1"><?= $stat_bookings ?>+</h3>
                        <p class="text-muted small mb-0">Lượt khách hàng tin chọn</p>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="luna-stat-card h-100">
                        <div class="luna-stat-icon"><i class="bi bi-star-fill"></i></div>
                        <h3 class="fw-bold text-primary mb-1"><?= number_format($stat_rating, 1) ?>/5</h3>
                        <p class="text-muted small mb-0">Đánh giá hài lòng</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- GIÁ TRỊ CỐT LÕI -->
    <section class="section-padding">
        <div class="container">
            <div class="text-center section-header">
                <p class="luna-kicker mb-2">GIÁ TRỊ CỐT LÕI</p>
                <h2 class="fw-bold">Vì sao khách hàng chọn <?= htmlspecialchars($cfg_salon_name) ?>?</h2>
                <p class="text-muted col-lg-6 mx-auto mb-0">
                    Bốn tiêu chuẩn chất lượng làm nên trải nghiệm khác biệt trong mỗi lần ghé thăm.
                </p>
            </div>

            <div class="row g-4">
                <div class="col-md-6 col-lg-3">
                    <div class="card about-feature-card h-100 border-0 shadow-sm p-4 text-center">
                        <div class="service-icon mx-auto mb-3"><i class="bi bi-scissors"></i></div>
                        <h5 class="fw-bold mb-2">Tay nghề chuẩn mực</h5>
                        <p class="text-muted small mb-0">
                            Đội ngũ stylist &amp; kỹ thuật viên spa được đào tạo bài bản, thường xuyên cập nhật xu hướng làm đẹp mới.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card about-feature-card h-100 border-0 shadow-sm p-4 text-center">
                        <div class="service-icon mx-auto mb-3"><i class="bi bi-droplet-half"></i></div>
                        <h5 class="fw-bold mb-2">Sản phẩm lành tính</h5>
                        <p class="text-muted small mb-0">
                            Cam kết sử dụng mỹ phẩm chăm sóc da và tinh chất dưỡng tóc nguồn gốc rõ ràng, dịu nhẹ và an toàn.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card about-feature-card h-100 border-0 shadow-sm p-4 text-center">
                        <div class="service-icon mx-auto mb-3"><i class="bi bi-flower2"></i></div>
                        <h5 class="fw-bold mb-2">Không gian thư thái</h5>
                        <p class="text-muted small mb-0">
                            Hương tinh dầu thiên nhiên, ánh sáng dịu ấm và âm nhạc nhẹ nhàng giúp bạn giải tỏa mọi căng thẳng.
                        </p>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card about-feature-card h-100 border-0 shadow-sm p-4 text-center">
                        <div class="service-icon mx-auto mb-3"><i class="bi bi-calendar2-check"></i></div>
                        <h5 class="fw-bold mb-2">Đặt lịch thông minh</h5>
                        <p class="text-muted small mb-0">
                            Chủ động chọn dịch vụ, chuyên viên yêu thích và khung giờ phù hợp trực tuyến mọi lúc mọi nơi.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- KHÔNG GIAN & TRẢI NGHIỆM -->
    <section class="section-padding bg-light">
        <div class="container">
            <div class="text-center section-header">
                <p class="luna-kicker mb-2">KHÔNG GIAN &amp; LIỆU TRÌNH</p>
                <h2 class="fw-bold">Trải nghiệm dịch vụ trọn vẹn</h2>
                <p class="text-muted col-lg-6 mx-auto mb-0">
                    Từ chăm sóc tóc thời thượng đến liệu trình spa dưỡng sinh thư giãn sâu.
                </p>
            </div>

            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card service-card border-0 shadow-sm h-100">
                        <img src="../images/luna_beauty_spa_service_images/images/services/goi-dau-duong-sinh.jpg" alt="Gội đầu dưỡng sinh thảo dược" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">
                            <h5 class="fw-bold mb-2">Gội Đầu Dưỡng Sinh</h5>
                            <p class="text-muted small mb-0">
                                Kết hợp thảo mộc thiên nhiên cùng kỹ thuật bấm huyệt cổ vai gáy giúp lưu thông khí huyết và ngủ ngon sâu giấc.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card service-card border-0 shadow-sm h-100">
                        <img src="../images/luna_beauty_spa_service_images/images/services/cham-soc-da.jpg" alt="Chăm sóc da chuyên sâu" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">
                            <h5 class="fw-bold mb-2">Chăm Sóc Da Chuyên Sâu</h5>
                            <p class="text-muted small mb-0">
                                Làm sạch sâu, cấp ẩm và phục hồi làn da sáng khỏe tự nhiên với quy trình chuẩn y khoa êm dịu.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card service-card border-0 shadow-sm h-100">
                        <img src="../images/luna_beauty_spa_service_images/images/services/massage-thu-gian.jpg" alt="Massage thư giãn toàn thân" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">
                            <h5 class="fw-bold mb-2">Massage Thư Giãn Spa</h5>
                            <p class="text-muted small mb-0">
                                Liệu pháp hương thơm tinh dầu và đá nóng giúp thả lỏng cơ thể, tái tạo năng lượng sau những ngày làm việc bận rộn.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- QUY TRÌNH PHỤC VỤ 4 BƯỚC & LIÊN HỆ -->
    <section class="section-padding">
        <div class="container">
            <div class="text-center section-header">
                <p class="luna-kicker mb-2">QUY TRÌNH PHỤC VỤ</p>
                <h2 class="fw-bold">4 bước trải nghiệm tại <?= htmlspecialchars($cfg_salon_name) ?></h2>
            </div>

            <div class="row g-4 mb-5">
                <div class="col-md-6 col-lg-3">
                    <div class="process-step-card h-100">
                        <span class="process-step-num">01</span>
                        <h5 class="fw-bold mt-3 mb-2">Đặt lịch trực tuyến</h5>
                        <p class="text-muted small mb-0">Chọn dịch vụ, chuyên viên và khung giờ thuận tiện ngay trên website.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="process-step-card h-100">
                        <span class="process-step-num">02</span>
                        <h5 class="fw-bold mt-3 mb-2">Đón tiếp &amp; Tư vấn</h5>
                        <p class="text-muted small mb-0">Thưởng thức trà thảo mộc và lắng nghe chuyên viên tư vấn liệu trình phù hợp.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="process-step-card h-100">
                        <span class="process-step-num">03</span>
                        <h5 class="fw-bold mt-3 mb-2">Chăm sóc chuyên sâu</h5>
                        <p class="text-muted small mb-0">Tận hưởng dịch vụ tỉ mỉ, nhẹ nhàng trong không gian riêng tư thư giãn.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3">
                    <div class="process-step-card h-100">
                        <span class="process-step-num">04</span>
                        <h5 class="fw-bold mt-3 mb-2">Chăm sóc sau liệu trình</h5>
                        <p class="text-muted small mb-0">Hướng dẫn giữ nếp tóc, dưỡng da tại nhà và lưu lịch sử hẹn tiện theo dõi.</p>
                    </div>
                </div>
            </div>

            <!-- CTA LIÊN HỆ -->
            <div class="booking-box text-center">
                <p class="luna-kicker mb-2">SẴN SÀNG PHỤC VỤ BẠN</p>
                <h2 class="fw-bold mb-2">Ghé thăm <?= htmlspecialchars($cfg_salon_name) ?> ngay hôm nay</h2>
                <p class="text-muted col-lg-7 mx-auto mb-4">
                    Địa chỉ: <strong><?= htmlspecialchars($cfg_salon_address) ?></strong> •
                    Giờ mở cửa: <strong><?= htmlspecialchars($cfg_open_time) ?> – <?= htmlspecialchars($cfg_close_time) ?></strong> (<?= htmlspecialchars($cfg_working_days_label) ?>)
                </p>
                <div class="d-flex justify-content-center flex-wrap gap-3">
                    <a href="booking.php" class="btn btn-primary booking-cta-btn">
                        Đặt lịch hẹn ngay <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="staff.php" class="btn btn-outline-primary px-4 py-3 fw-semibold">
                        Xem đội ngũ chuyên viên
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- FOOTER CHUNG -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>

</body>
</html>
