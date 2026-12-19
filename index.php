<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/db.php';
$cfg_salon_name    = get_salon_name($pdo);
$cfg_salon_slogan  = get_setting($pdo, 'salon_slogan', 'Chăm sóc vẻ đẹp của bạn');
$cfg_salon_hotline = get_setting($pdo, 'salon_hotline', '0900 000 000');
$cfg_salon_email   = get_setting($pdo, 'salon_email', 'salon@example.com');
$cfg_salon_address = get_setting($pdo, 'salon_address', '123 Đường ABC');
$cfg_salon_fb      = get_setting($pdo, 'salon_facebook', '');
$cfg_salon_zalo    = get_setting($pdo, 'salon_zalo', '');
$cfg_salon_maps    = get_setting($pdo, 'salon_google_maps', '');
$cfg_salon_logo    = get_setting($pdo, 'salon_logo', '');
$cfg_salon_banner  = get_setting($pdo, 'salon_banner', '');
$cfg_logo_src      = (!empty($cfg_salon_logo) && file_exists(__DIR__ . '/' . $cfg_salon_logo)) ? $cfg_salon_logo : 'images/Bi%E1%BB%83u%20t%C6%B0%E1%BB%A3ng%20Spa%20Sang%20Tr%E1%BB%8Dng%20Ch%E1%BB%AF%20L.png';
$cfg_banner_src    = (!empty($cfg_salon_banner) && file_exists(__DIR__ . '/' . $cfg_salon_banner)) ? $cfg_salon_banner : 'images/Luna%20Beauty%20%26%20Spa%20Luxury%20Banner.png';
$cfg_open_time     = get_setting($pdo, 'open_time', '08:00');
$cfg_close_time    = get_setting($pdo, 'close_time', '21:00');
$cfg_closed_days   = get_setting($pdo, 'closed_days', 'none');
$cfg_working_days_label = match ($cfg_closed_days) {
    'Sunday' => 'Thứ 2 - Thứ 7 (Nghỉ Chủ nhật)',
    'Monday' => 'Thứ 3 - Chủ nhật (Nghỉ Thứ 2)',
    default  => 'Thứ 2 - Chủ nhật'
};
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta
        name="description"
        content="Website quản lý lịch hẹn và dịch vụ tiệm tóc spa"
    >

    <title><?= htmlspecialchars($cfg_salon_name) ?> - <?= htmlspecialchars($cfg_salon_slogan) ?></title>

    <!-- Bootstrap 5 & Icons -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >
    <link rel="icon" type="image/png" href="<?= htmlspecialchars($cfg_logo_src) ?>">

    <!-- CSS của website -->
    <link rel="stylesheet" href="css/style.css">

    <!-- Kiểm tra nếu mở nhầm file trực tiếp -->
    <script>
        if (window.location.protocol === 'file:') {
            alert('⚠️ BẠN ĐANG MỞ FILE TRỰC TIẾP (file:///)\n\nCác trang PHP (Dịch vụ, Đặt lịch, Nhân viên, Đăng nhập...) không thể chạy nếu mở trực tiếp bằng chuột!\n\n👉 Vui lòng chạy file start_server.bat rồi mở trình duyệt truy cập:\nhttp://lunabeautyspa.local (hoặc http://localhost:8000)');
        }
    </script>
</head>

<body>

    <!-- =========================
         NAVBAR
    ========================== -->
    <?php
    $nav_prefix  = '';
    $active_page = 'home';
    require __DIR__ . '/includes/navbar.php';
    ?>


    <!-- =========================
         HERO
    ========================== -->
    <section id="home" class="hero-section">

        <div class="container text-center">

            <!-- Lời chào & Tiêu đề chính -->
            <div class="hero-header mx-auto mb-4" style="max-width: 860px;">

                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 mb-3 rounded-pill hero-badge-pill">
                    <span class="badge bg-primary rounded-pill px-2 py-1" style="font-size: 0.72rem;">HOT</span>
                    <span class="text-primary fw-bold text-uppercase small" style="letter-spacing: 0.5px;">
                        Chào mừng đến với <?= htmlspecialchars($cfg_salon_name) ?>
                    </span>
                </div>

                <h1 class="display-4 fw-bold mb-3 hero-title">
                    <?= htmlspecialchars($cfg_salon_slogan) ?>
                </h1>

                <p class="lead text-muted mb-4 mx-auto" style="max-width: 680px;">
                    Cung cấp các dịch vụ chăm sóc tóc, da và thư giãn với đội ngũ nhân viên chuyên nghiệp.
                </p>

                <!-- Nút thao tác & Đồng hồ thời gian thực -->
                <div class="d-flex justify-content-center align-items-center gap-3 flex-wrap mb-2">

                    <a
                        href="pages/services.php"
                        class="btn btn-primary btn-lg px-4 shadow-sm fw-semibold"
                    >
                        Xem dịch vụ
                    </a>

                    <a
                        href="pages/booking.php"
                        class="btn btn-outline-dark btn-lg px-4 fw-semibold"
                    >
                        Đặt lịch ngay
                    </a>

                    <!-- Ngày giờ trực tiếp dạng thanh sang trọng -->
                    <div class="current-time-bar shadow-sm">
                        <span class="text-muted small me-1">📅 Ngày:</span>
                        <span id="currentDate" class="text-primary fw-semibold me-3"></span>
                        <span class="text-muted small me-1">⏰ Giờ:</span>
                        <span id="currentTime" class="text-primary fw-bold"></span>
                    </div>

                </div>

            </div>

        </div>

        <!-- Banner Trang Chủ ở chính giữa background, co giãn theo kích thước màn hình, siêu nét HD -->
        <div class="hero-banner-wrapper">
            <div class="hero-banner-inner mx-auto">
                <a href="pages/booking.php" title="Bấm để đặt lịch ngay">
                    <img
                        src="<?= htmlspecialchars($cfg_banner_src) ?>"
                        alt="Banner <?= htmlspecialchars($cfg_salon_name) ?>"
                        class="hero-banner-img img-fluid shadow-lg"
                    >
                </a>
            </div>
        </div>

        <script>
            (function() {
                function updateLiveClock() {
                    const now = new Date();
                    const dEl = document.getElementById("currentDate");
                    const tEl = document.getElementById("currentTime");
                    if (dEl) {
                        dEl.textContent = now.toLocaleDateString("vi-VN", {
                            weekday: "long",
                            day: "2-digit",
                            month: "2-digit",
                            year: "numeric"
                        });
                    }
                    if (tEl) {
                        tEl.textContent = now.toLocaleTimeString("vi-VN", {
                            hour: "2-digit",
                            minute: "2-digit",
                            second: "2-digit"
                        });
                    }
                }
                updateLiveClock();
                setInterval(updateLiveClock, 1000);
            })();
        </script>

    </section>


    <!-- =========================
         GIỚI THIỆU
    ========================== -->
    <section id="about" class="section-padding">

        <div class="container">

            <div class="text-center section-header">

                <p class="text-primary fw-bold mb-2">
                    GIỚI THIỆU
                </p>

                <h2 class="fw-bold">
                    Về <?= htmlspecialchars($cfg_salon_name) ?>
                </h2>

                <p class="text-muted">
                    <?= htmlspecialchars($cfg_salon_slogan) ?>
                </p>

            </div>


            <div class="row align-items-center g-4">

                <div class="col-lg-6">

                    <h3 class="fw-bold mb-3">
                        Chăm sóc chuyên nghiệp - Phục vụ tận tâm
                    </h3>

                    <p class="text-muted">
                        <?= htmlspecialchars($cfg_salon_name) ?> cung cấp nhiều dịch vụ chăm sóc tóc,
                        chăm sóc da và thư giãn phù hợp với nhu cầu của
                        khách hàng.
                    </p>

                    <p class="text-muted mb-4">
                        Website được xây dựng nhằm giúp khách hàng dễ dàng
                        tìm hiểu dịch vụ và thực hiện đặt lịch.
                    </p>

                    <a href="pages/about.php" class="btn btn-outline-primary px-4 py-2 fw-semibold">
                        Tìm hiểu thêm về chúng tôi →
                    </a>

                </div>


                <div class="col-lg-6 mt-4 mt-lg-0">

                    <div class="about-box">

                        <div class="row text-center">

                            <div class="col-4">

                                <h3 class="text-primary fw-bold">
                                    10+
                                </h3>

                                <p>
                                    Dịch vụ
                                </p>

                            </div>

                            <div class="col-4">

                                <h3 class="text-primary fw-bold">
                                    5+
                                </h3>

                                <p>
                                    Nhân viên
                                </p>

                            </div>

                            <div class="col-4">

                                <h3 class="text-primary fw-bold">
                                    100+
                                </h3>

                                <p>
                                    Khách hàng
                                </p>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =========================
         DỊCH VỤ
    ========================== -->
    <section id="services" class="section-padding bg-light">

        <div class="container">

            <div class="text-center section-header">

                <p class="text-primary fw-bold mb-2">
                    DỊCH VỤ
                </p>

                <h2 class="fw-bold">
                    Các dịch vụ nổi bật
                </h2>

                <p class="text-muted">
                    Lựa chọn dịch vụ phù hợp với nhu cầu của bạn.
                </p>

            </div>


            <div class="row g-4">

                <!-- Dịch vụ 1 -->
                <div class="col-md-6 col-lg-4">

                    <div class="card service-card h-100 border-0 shadow-sm">

                        <img src="images/luna_beauty_spa_service_images/images/services/cat-toc.jpg" alt="Dịch vụ cắt tóc" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">

                            <div class="service-icon">
                                ✂️
                            </div>

                            <h4 class="fw-bold mt-3">
                                Cắt tóc
                            </h4>

                            <p class="text-muted">
                                Cắt và tạo kiểu tóc phù hợp với khuôn mặt
                                và phong cách của khách hàng.
                            </p>

                            <div class="service-info">

                                <p class="mb-1">
                                    <strong>Giá:</strong>
                                    100.000 VNĐ
                                </p>

                                <p class="mb-3">
                                    <strong>Thời gian:</strong>
                                    30 phút
                                </p>

                            </div>

                            <a
                                href="pages/booking.php?service_id=1"
                                class="btn btn-outline-primary w-100 booking-btn text-center"
                            >
                                Đặt lịch
                            </a>

                        </div>

                    </div>

                </div>


                <!-- Dịch vụ 2 -->
                <div class="col-md-6 col-lg-4">

                    <div class="card service-card h-100 border-0 shadow-sm">

                        <img src="images/luna_beauty_spa_service_images/images/services/goi-dau-duong-sinh.jpg" alt="Dịch vụ gội đầu dưỡng sinh" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">

                            <div class="service-icon">
                                🧴
                            </div>

                            <h4 class="fw-bold mt-3">
                                Gội đầu dưỡng sinh
                            </h4>

                            <p class="text-muted">
                                Thư giãn với dịch vụ gội đầu kết hợp
                                massage và chăm sóc da đầu.
                            </p>

                            <div class="service-info">

                                <p class="mb-1">
                                    <strong>Giá:</strong>
                                    150.000 VNĐ
                                </p>

                                <p class="mb-3">
                                    <strong>Thời gian:</strong>
                                    45 phút
                                </p>

                            </div>

                            <a
                                href="pages/booking.php?service_id=2"
                                class="btn btn-outline-primary w-100 booking-btn text-center"
                            >
                                Đặt lịch
                            </a>

                        </div>

                    </div>

                </div>


                <!-- Dịch vụ 3 -->
                <div class="col-md-6 col-lg-4">

                    <div class="card service-card h-100 border-0 shadow-sm">

                        <img src="images/luna_beauty_spa_service_images/images/services/cham-soc-da.jpg" alt="Dịch vụ chăm sóc da" class="service-card-image" loading="lazy">
                        <div class="card-body p-4">

                            <div class="service-icon">
                                💆
                            </div>

                            <h4 class="fw-bold mt-3">
                                Chăm sóc da
                            </h4>

                            <p class="text-muted">
                                Chăm sóc và làm sạch da với quy trình
                                phù hợp cho từng khách hàng.
                            </p>

                            <div class="service-info">

                                <p class="mb-1">
                                    <strong>Giá:</strong>
                                    250.000 VNĐ
                                </p>

                                <p class="mb-3">
                                    <strong>Thời gian:</strong>
                                    60 phút
                                </p>

                            </div>

                            <a
                                href="pages/booking.php?service_id=3"
                                class="btn btn-outline-primary w-100 booking-btn text-center"
                            >
                                Đặt lịch
                            </a>

                        </div>

                    </div>

                </div>

            </div>

            <div class="text-center mt-3">
                <a href="pages/services.php" class="btn btn-outline-primary px-4 py-2">
                    Xem tất cả dịch vụ & bảng giá đầy đủ →
                </a>
            </div>

        </div>

    </section>


    <!-- =========================
         NHÂN VIÊN
    ========================== -->
    <section id="staff" class="section-padding">

        <div class="container">

            <div class="text-center section-header">

                <p class="text-primary fw-bold mb-2">
                    ĐỘI NGŨ
                </p>

                <h2 class="fw-bold">
                    Nhân viên của chúng tôi
                </h2>

                <p class="text-muted">
                    Đội ngũ nhân viên luôn sẵn sàng phục vụ khách hàng.
                </p>

            </div>


            <div class="row g-4">

                <!-- Nhân viên 1 -->
                <div class="col-md-4">

                    <div class="card staff-card border-0 shadow-sm">

                        <div class="card-body text-center p-4">

                            <img src="images/staff/Nh%C3%A2n%20Vi%C3%AAn%20%281%29.png" alt="Ảnh Minh Nguyễn" class="staff-avatar-image" loading="lazy">

                            <h4 class="fw-bold mt-3">
                                Minh Nguyễn
                            </h4>

                            <p class="text-primary">
                                Thợ cắt tóc
                            </p>

                            <p class="text-muted">
                                Chuyên cắt tóc nam và tạo kiểu tóc.
                            </p>

                        </div>

                    </div>

                </div>


                <!-- Nhân viên 2 -->
                <div class="col-md-4">

                    <div class="card staff-card border-0 shadow-sm">

                        <div class="card-body text-center p-4">

                            <img src="images/staff/Nh%C3%A2n%20Vi%C3%AAn%20%282%29.png" alt="Ảnh Lan Trần" class="staff-avatar-image" loading="lazy">

                            <h4 class="fw-bold mt-3">
                                Lan Trần
                            </h4>

                            <p class="text-primary">
                                Chuyên viên Spa
                            </p>

                            <p class="text-muted">
                                Chuyên chăm sóc da và thư giãn.
                            </p>

                        </div>

                    </div>

                </div>


                <!-- Nhân viên 3 -->
                <div class="col-md-4">

                    <div class="card staff-card border-0 shadow-sm">

                        <div class="card-body text-center p-4">

                            <img src="images/staff/Nh%C3%A2n%20Vi%C3%AAn%20%283%29.png" alt="Ảnh Hoàng Phạm" class="staff-avatar-image" loading="lazy">

                            <h4 class="fw-bold mt-3">
                                Hoàng Phạm
                            </h4>

                            <p class="text-primary">
                                Kỹ thuật viên
                            </p>

                            <p class="text-muted">
                                Chuyên các dịch vụ chăm sóc tóc.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

            <div class="text-center mt-3">
                <a href="pages/staff.php" class="btn btn-outline-primary px-4 py-2">
                    Xem toàn bộ đội ngũ chuyên viên →
                </a>
            </div>

        </div>

    </section>


    <!-- =========================
         ĐẶT LỊCH
    ========================== -->
    <section id="booking" class="section-padding bg-light">

        <div class="container">

            <div class="booking-box text-center">

                <p class="text-primary fw-bold mb-2">
                    ĐẶT LỊCH
                </p>

                <h2 class="fw-bold mb-3">
                    Bạn muốn đặt lịch hẹn?
                </h2>

                <p class="text-muted">
                    Chọn dịch vụ yêu thích và đặt lịch hẹn trực tuyến nhanh chóng chỉ trong vài thao tác đơn giản.
                </p>


                <!-- Giờ hoạt động -->
                <div class="business-hours">

                    <div class="row g-4">

                        <div class="col-md-4">

                            <h5 class="fw-bold">
                                📅 Ngày hoạt động
                            </h5>

                            <p class="mb-0 text-muted">
                                <?= htmlspecialchars($cfg_working_days_label) ?>
                            </p>

                        </div>


                        <div class="col-md-4">

                            <h5 class="fw-bold">
                                🕐 Giờ hoạt động
                            </h5>

                            <p class="mb-0 text-muted">
                                <?= htmlspecialchars($cfg_open_time) ?> - <?= htmlspecialchars($cfg_close_time) ?>
                            </p>

                        </div>


                        <div class="col-md-4">

                            <h5 class="fw-bold">
                                📞 Điện thoại hỗ trợ
                            </h5>

                            <p class="mb-0 text-muted">
                                <?= htmlspecialchars($cfg_salon_hotline) ?>
                            </p>

                        </div>

                    </div>

                </div>


                <div class="mt-2">
                    <a
                        href="pages/booking.php"
                        class="btn btn-primary booking-cta-btn"
                    >
                        Đi tới trang Đặt lịch ngay →
                    </a>
                </div>

            </div>

        </div>

    </section>


    <!-- =========================
         FOOTER
    ========================== -->
    <?php require __DIR__ . '/includes/footer.php'; ?>


    <!-- =========================
         BOOTSTRAP JAVASCRIPT
    ========================== -->
    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    ></script>


    <!-- =========================
         JAVASCRIPT CỦA WEBSITE
    ========================== -->
    <script src="js/main.js"></script>

</body>
</html>