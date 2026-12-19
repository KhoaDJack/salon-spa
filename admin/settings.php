<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Chỉ Super Admin ('admin') hoặc Quản lý ('manager') mới có quyền sửa cài đặt hệ thống
check_admin_permission(['admin', 'manager']);

$message = '';
$message_type = 'success';
$active_tab = $_GET['tab'] ?? 'operating';

// =========================================================================
// XỬ LÝ LƯU CẤU HÌNH (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. CẬP NHẬT THỜI GIAN VẬN HÀNH (F8.1)
    if ($action === 'save_operating') {
        $open_time     = trim($_POST['open_time'] ?? '08:00');
        $close_time    = trim($_POST['close_time'] ?? '21:00');
        $slot_duration = (int)($_POST['slot_duration'] ?? 30);
        $closed_days   = trim($_POST['closed_days'] ?? 'none');
        $raw_holidays  = trim($_POST['holiday_dates'] ?? '');
        $holiday_list  = $raw_holidays !== '' ? preg_split('/[\s,;]+/', $raw_holidays, -1, PREG_SPLIT_NO_EMPTY) : [];
        $holiday_dates = implode(', ', $holiday_list);

        if (empty($open_time) || empty($close_time)) {
            $message = 'Vui lòng điền đầy đủ giờ mở cửa và giờ đóng cửa.';
            $message_type = 'danger';
        } elseif (strtotime($open_time) >= strtotime($close_time)) {
            $message = 'Giờ mở cửa phải trước giờ đóng cửa của salon!';
            $message_type = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, group_name) 
                    VALUES (:k, :v, 'operating') 
                    ON DUPLICATE KEY UPDATE setting_value = :v
                ");

                $settings_to_save = [
                    'open_time'     => $open_time,
                    'close_time'    => $close_time,
                    'slot_duration' => (string)$slot_duration,
                    'closed_days'   => $closed_days,
                    'holiday_dates' => $holiday_dates
                ];

                foreach ($settings_to_save as $k => $v) {
                    $stmt->execute([':k' => $k, ':v' => $v]);
                }

                $pdo->commit();
                $message = 'Đã lưu cấu hình thời gian vận hành & khung giờ hẹn thành công!';
                $active_tab = 'operating';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log($e->getMessage());
                $message = 'Lỗi khi lưu thời gian vận hành: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 2. CẬP NHẬT QUY TẮC ĐẶT & HỦY LỊCH (F8.2)
    elseif ($action === 'save_rules') {
        $min_booking_advance_hours = max(0, (int)($_POST['min_booking_advance_hours'] ?? 1));
        $max_booking_advance_days  = max(1, (int)($_POST['max_booking_advance_days'] ?? 30));
        $cancel_limit_hours        = max(0, (int)($_POST['cancel_limit_hours'] ?? 2));

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO system_settings (setting_key, setting_value, group_name) 
                VALUES (:k, :v, 'rules') 
                ON DUPLICATE KEY UPDATE setting_value = :v
            ");

            $rules_to_save = [
                'min_booking_advance_hours' => (string)$min_booking_advance_hours,
                'max_booking_advance_days'  => (string)$max_booking_advance_days,
                'cancel_limit_hours'        => (string)$cancel_limit_hours
            ];

            foreach ($rules_to_save as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => $v]);
            }

            $pdo->commit();
            $message = 'Đã lưu quy tắc đặt & hủy lịch hẹn thành công!';
            $active_tab = 'rules';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            $message = 'Lỗi khi lưu quy tắc đặt/hủy: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }

    // 3. CẬP NHẬT THÔNG TIN CỬA HÀNG & THƯƠNG HIỆU (F8.3)
    elseif ($action === 'save_branding') {
        $salon_name        = trim($_POST['salon_name'] ?? '');
        $salon_slogan      = trim($_POST['salon_slogan'] ?? '');
        $salon_hotline     = trim($_POST['salon_hotline'] ?? '');
        $salon_email       = trim($_POST['salon_email'] ?? '');
        $salon_address     = trim($_POST['salon_address'] ?? '');
        $salon_google_maps = trim($_POST['salon_google_maps'] ?? '');
        $salon_facebook    = trim($_POST['salon_facebook'] ?? '');
        $salon_zalo        = trim($_POST['salon_zalo'] ?? '');

        if (empty($salon_name) || empty($salon_hotline)) {
            $message = 'Tên tiệm và Số hotline là các thông tin bắt buộc.';
            $message_type = 'danger';
            $active_tab = 'branding';
        } else {
            $upload_error = '';
            $upload_dir = __DIR__ . '/../uploads/branding';
            if (!is_dir($upload_dir)) {
                @mkdir($upload_dir, 0777, true);
            }

            $brand_to_save = [
                'salon_name'        => $salon_name,
                'salon_slogan'      => $salon_slogan,
                'salon_hotline'     => $salon_hotline,
                'salon_email'       => $salon_email,
                'salon_address'     => $salon_address,
                'salon_google_maps' => $salon_google_maps,
                'salon_facebook'    => $salon_facebook,
                'salon_zalo'        => $salon_zalo
            ];

            // Xử lý yêu cầu Xóa Logo về trống trơn
            if (!empty($_POST['remove_salon_logo'])) {
                $brand_to_save['salon_logo'] = '';
            }

            // Xử lý yêu cầu Xóa Banner về trống trơn
            if (!empty($_POST['remove_salon_banner'])) {
                $brand_to_save['salon_banner'] = '';
            }

            // Kiểm tra & xử lý upload ảnh Logo (nếu người dùng có chọn file)
            if (isset($_FILES['salon_logo']) && $_FILES['salon_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $logo_name = $_FILES['salon_logo']['name'] ?? '';
                $ext = strtolower(pathinfo($logo_name, PATHINFO_EXTENSION));
                $allowed_logo_exts = ['png', 'jpg', 'jpeg', 'webp', 'svg'];

                if ($_FILES['salon_logo']['error'] !== UPLOAD_ERR_OK) {
                    $upload_error = 'Lỗi khi tải lên file Logo (dung lượng vượt mức cho phép hoặc file bị lỗi).';
                } elseif (!in_array($ext, $allowed_logo_exts, true)) {
                    $upload_error = "Từ chối tải lên Logo: File \"" . htmlspecialchars($logo_name) . "\" (định dạng .$ext) không hợp lệ! Hệ thống chỉ chấp nhận file ảnh (.png, .jpg, .jpeg, .webp, .svg).";
                } elseif ($_FILES['salon_logo']['size'] > 2 * 1024 * 1024) {
                    $upload_error = "Từ chối tải lên Logo: File \"" . htmlspecialchars($logo_name) . "\" vượt quá dung lượng tối đa 2MB!";
                } else {
                    $dest_logo = 'uploads/branding/logo_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['salon_logo']['tmp_name'], __DIR__ . '/../' . $dest_logo)) {
                        $brand_to_save['salon_logo'] = $dest_logo;
                    } else {
                        $upload_error = 'Không thể lưu file Logo lên máy chủ.';
                    }
                }
            }

            // Kiểm tra & xử lý upload ảnh Banner (nếu người dùng có chọn file)
            if (empty($upload_error) && isset($_FILES['salon_banner']) && $_FILES['salon_banner']['error'] !== UPLOAD_ERR_NO_FILE) {
                $banner_name = $_FILES['salon_banner']['name'] ?? '';
                $ext = strtolower(pathinfo($banner_name, PATHINFO_EXTENSION));
                $allowed_banner_exts = ['png', 'jpg', 'jpeg', 'webp'];

                if ($_FILES['salon_banner']['error'] !== UPLOAD_ERR_OK) {
                    $upload_error = 'Lỗi khi tải lên file Banner (dung lượng vượt mức cho phép hoặc file bị lỗi).';
                } elseif (!in_array($ext, $allowed_banner_exts, true)) {
                    $upload_error = "Từ chối tải lên Banner: File \"" . htmlspecialchars($banner_name) . "\" (định dạng .$ext) không hợp lệ! Hệ thống chỉ chấp nhận file ảnh (.png, .jpg, .jpeg, .webp).";
                } elseif ($_FILES['salon_banner']['size'] > 5 * 1024 * 1024) {
                    $upload_error = "Từ chối tải lên Banner: File \"" . htmlspecialchars($banner_name) . "\" vượt quá dung lượng tối đa 5MB!";
                } else {
                    $dest_banner = 'uploads/branding/banner_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['salon_banner']['tmp_name'], __DIR__ . '/../' . $dest_banner)) {
                        $brand_to_save['salon_banner'] = $dest_banner;
                    } else {
                        $upload_error = 'Không thể lưu file Banner lên máy chủ.';
                    }
                }
            }

            if (!empty($upload_error)) {
                $message = $upload_error;
                $message_type = 'danger';
                $active_tab = 'branding';
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("
                        INSERT INTO system_settings (setting_key, setting_value, group_name) 
                        VALUES (:k, :v, 'branding') 
                        ON DUPLICATE KEY UPDATE setting_value = :v
                    ");

                    foreach ($brand_to_save as $k => $v) {
                        $stmt->execute([':k' => $k, ':v' => $v]);
                    }

                    $pdo->commit();
                    $message = 'Đã cập nhật thông tin thương hiệu & cửa hàng thành công!';
                    $active_tab = 'branding';
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log($e->getMessage());
                    $message = 'Lỗi khi lưu thông tin thương hiệu: ' . $e->getMessage();
                    $message_type = 'danger';
                    $active_tab = 'branding';
                }
            }
        }
    }
}

// =========================================================================
// LẤY DỮ LIỆU CẤU HÌNH HIỆN TẠI TỪ CSDL
// =========================================================================
$settings = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $settings = [];
}

// Giá trị mặc định an toàn nếu chưa có trong DB
$val_open_time     = $settings['open_time'] ?? '08:00';
$val_close_time    = $settings['close_time'] ?? '21:00';
$val_slot_duration = (int)($settings['slot_duration'] ?? 30);
$val_closed_days   = $settings['closed_days'] ?? 'none';
$val_holiday_dates = $settings['holiday_dates'] ?? '2026-01-01,2026-04-30,2026-05-01,2026-09-02';

$val_min_advance   = (int)($settings['min_booking_advance_hours'] ?? 1);
$val_max_advance   = (int)($settings['max_booking_advance_days'] ?? 30);
$val_cancel_limit  = (int)($settings['cancel_limit_hours'] ?? 2);

$val_salon_name    = $settings['salon_name'] ?? 'Luna Beauty & Spa';
$val_salon_slogan  = $settings['salon_slogan'] ?? 'Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn';
$val_salon_hotline = $settings['salon_hotline'] ?? '0900 000 000';
$val_salon_email   = $settings['salon_email'] ?? 'contact@salonspa.vn';
$val_salon_address = $settings['salon_address'] ?? '123 Đường ABC, Phường 1, Quận 1, TP. Hồ Chí Minh';
$val_salon_maps    = $settings['salon_google_maps'] ?? '';
$val_salon_fb      = $settings['salon_facebook'] ?? '';
$val_salon_zalo    = $settings['salon_zalo'] ?? '';
$val_salon_logo    = $settings['salon_logo'] ?? '';
$val_salon_banner  = $settings['salon_banner'] ?? '';
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cấu Hình Hệ Thống & Thương Hiệu - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .settings-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .nav-pills .nav-link {
            font-size: 1rem;
            font-weight: 600;
            padding: 12px 20px;
            border-radius: 8px;
            color: #495057;
            transition: all 0.2s ease;
        }
        .nav-pills .nav-link:hover {
            background-color: #e9ecef;
        }
        .nav-pills .nav-link.active {
            background-color: #0d6efd;
            color: #fff;
            box-shadow: 0 4px 10px rgba(13, 110, 253, 0.3);
        }
        .preview-slot-badge {
            font-size: 0.85rem;
            padding: 6px 10px;
            border-radius: 6px;
            background: #eef4ff;
            color: #0d6efd;
            border: 1px solid #b6d4fe;
            display: inline-block;
            margin: 2px;
        }
        .preview-img-box {
            max-width: 140px;
            max-height: 140px;
            object-fit: contain;
            border-radius: 8px;
            border: 2px dashed #ced4da;
            padding: 4px;
            background: #fff;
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
                <a class="nav-link text-white-50" href="users.php">
                    <i class="bi bi-shield-check me-1 text-success"></i> Tài khoản & RBAC
                </a>
                <a class="nav-link text-white fw-semibold active" href="settings.php">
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
                    <i class="bi bi-sliders2-vertical text-primary me-2"></i>Cấu Hình Hệ Thống & Thương Hiệu
                </h3>
                <p class="text-muted mb-0 small">
                    Quản lý thời gian mở/đóng cửa, bước slot, chính sách đặt/hủy và thông tin nhận diện thương hiệu
                </p>
            </div>
            <div class="mt-3 mt-md-0">
                <a href="../pages/booking.php" target="_blank" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-calendar-event me-1"></i> Xem Giao Diện Đặt Lịch
                </a>
            </div>
        </div>

        <div class="row g-4">

            <!-- CỘT TRÁI: DANH SÁCH TAB ĐIỀU HƯỚNG -->
            <div class="col-lg-3 col-md-4">
                <div class="card settings-card bg-white p-3">
                    <ul class="nav nav-pills flex-column gap-2" id="settingsTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link w-100 text-start <?= ($active_tab === 'operating') ? 'active' : '' ?>" 
                                    id="tab-operating-btn" data-bs-toggle="pill" data-bs-target="#tab-operating" type="button">
                                <i class="bi bi-clock-history me-2"></i> Thời Gian Vận Hành & Slot
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link w-100 text-start <?= ($active_tab === 'rules') ? 'active' : '' ?>" 
                                    id="tab-rules-btn" data-bs-toggle="pill" data-bs-target="#tab-rules" type="button">
                                <i class="bi bi-shield-check me-2"></i> Quy Tắc Đặt & Hủy Lịch
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link w-100 text-start <?= ($active_tab === 'branding') ? 'active' : '' ?>" 
                                    id="tab-branding-btn" data-bs-toggle="pill" data-bs-target="#tab-branding" type="button">
                                <i class="bi bi-shop me-2"></i> Thông Tin Tiệm & Thương Hiệu
                            </button>
                        </li>
                    </ul>

                    <div class="mt-4 p-3 bg-light rounded small text-muted border">
                        <div class="fw-bold text-dark mb-1"><i class="bi bi-info-circle text-primary me-1"></i> Lưu ý quản trị:</div>
                        Các thay đổi tại trang này sẽ lập tức có hiệu lực trên toàn bộ website công khai và quy trình đặt lịch của khách hàng.
                    </div>
                </div>
            </div>

            <!-- CỘT PHẢI: NỘI DUNG TỪNG TAB -->
            <div class="col-lg-9 col-md-8">
                <div class="tab-content" id="settingsTabsContent">

                    <!-- ========================================================================= -->
                    <!-- TAB 1: THỜI GIAN VẬN HÀNH & SLOT (F8.1) -->
                    <!-- ========================================================================= -->
                    <div class="tab-pane fade <?= ($active_tab === 'operating') ? 'show active' : '' ?>" id="tab-operating" role="tabpanel">
                        <div class="card settings-card bg-white">
                            <div class="card-header bg-white py-3 border-bottom">
                                <h5 class="fw-bold mb-0 text-dark">
                                    <i class="bi bi-clock text-primary me-2"></i>Cấu Hình Thời Gian Vận Hành & Khung Giờ (F8.1)
                                </h5>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" action="settings.php?tab=operating">
                                    <input type="hidden" name="action" value="save_operating">

                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Giờ Mở Cửa Đón Khách <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-sunrise"></i></span>
                                                <input type="time" name="open_time" id="input_open_time" class="form-control form-control-lg" 
                                                       value="<?= htmlspecialchars($val_open_time) ?>" required onchange="renderSlotPreview()">
                                            </div>
                                            <div class="form-text">Khung giờ hẹn đầu tiên trong ngày mà khách hàng có thể chọn.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Giờ Đóng Cửa Salon <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-sunset"></i></span>
                                                <input type="time" name="close_time" id="input_close_time" class="form-control form-control-lg" 
                                                       value="<?= htmlspecialchars($val_close_time) ?>" required onchange="renderSlotPreview()">
                                            </div>
                                            <div class="form-text">Giờ kết thúc phục vụ mọi lịch hẹn trong ngày.</div>
                                        </div>
                                    </div>

                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Bước Nhảy Khung Giờ (Slot Duration) <span class="text-danger">*</span></label>
                                            <select name="slot_duration" id="input_slot_duration" class="form-select form-select-lg" onchange="renderSlotPreview()" required>
                                                <option value="15" <?= ($val_slot_duration === 15) ? 'selected' : '' ?>>15 phút (Slot ngắn)</option>
                                                <option value="30" <?= ($val_slot_duration === 30) ? 'selected' : '' ?>>30 phút (Chuẩn Salon & Spa)</option>
                                                <option value="45" <?= ($val_slot_duration === 45) ? 'selected' : '' ?>>45 phút</option>
                                                <option value="60" <?= ($val_slot_duration === 60) ? 'selected' : '' ?>>60 phút (1 tiếng / slot)</option>
                                            </select>
                                            <div class="form-text">Khoảng cách giữa các khung giờ khách hàng chọn khi đặt lịch.</div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Ngày Nghỉ Cố Định Trong Tuần</label>
                                            <select name="closed_days" class="form-select form-select-lg">
                                                <option value="none" <?= ($val_closed_days === 'none') ? 'selected' : '' ?>>Không nghỉ (Mở cửa tất cả các ngày trong tuần)</option>
                                                <option value="Monday" <?= ($val_closed_days === 'Monday') ? 'selected' : '' ?>>Thứ 2 hằng tuần</option>
                                                <option value="Sunday" <?= ($val_closed_days === 'Sunday') ? 'selected' : '' ?>>Chủ nhật hằng tuần</option>
                                            </select>
                                            <div class="form-text">Salon sẽ tự động khóa lịch đặt trực tuyến vào ngày nghỉ này.</div>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Danh Sách Ngày Nghỉ Lễ & Nghỉ Đột Xuất</label>
                                        <textarea name="holiday_dates" class="form-control font-monospace" rows="2" 
                                                  placeholder="2026-01-01, 2026-04-30, 2026-05-01, 2026-09-02"><?= htmlspecialchars($val_holiday_dates) ?></textarea>
                                        <div class="form-text">
                                            Nhập các ngày nghỉ theo định dạng <code>YYYY-MM-DD</code>, ngăn cách nhau bằng dấu phẩy. Khách hàng sẽ bị chặn đặt lịch vào các ngày này.
                                        </div>
                                    </div>

                                    <!-- XEM TRƯỚC CÁC KHUNG GIỜ HẸN SẼ TẠO RA (LIVE PREVIEW) -->
                                    <div class="mb-4 p-3 bg-light rounded border">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <div class="fw-bold text-dark">
                                                <i class="bi bi-eye text-primary me-1"></i>Trực quan hóa các khung giờ hẹn tạo ra cho khách:
                                            </div>
                                            <span class="badge bg-primary" id="previewSlotCount">0 khung giờ</span>
                                        </div>
                                        <div id="slotPreviewContainer" class="d-flex flex-wrap gap-1">
                                            <!-- JS sẽ điền động -->
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg fw-semibold shadow-sm">
                                        <i class="bi bi-save me-1"></i> Lưu Cấu Hình Thời Gian
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================================= -->
                    <!-- TAB 2: QUY TẮC ĐẶT & HỦY LỊCH (F8.2) -->
                    <!-- ========================================================================= -->
                    <div class="tab-pane fade <?= ($active_tab === 'rules') ? 'show active' : '' ?>" id="tab-rules" role="tabpanel">
                        <div class="card settings-card bg-white">
                            <div class="card-header bg-white py-3 border-bottom">
                                <h5 class="fw-bold mb-0 text-dark">
                                    <i class="bi bi-shield-check text-primary me-2"></i>Quy Tắc Đặt & Hủy Lịch Hẹn (F8.2)
                                </h5>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" action="settings.php?tab=rules">
                                    <input type="hidden" name="action" value="save_rules">

                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Thời Gian Đặt Trước Tối Thiểu (Giờ) <span class="text-danger">*</span></label>
                                        <div class="input-group" style="max-width: 320px;">
                                            <input type="number" name="min_booking_advance_hours" class="form-control form-control-lg" 
                                                   value="<?= $val_min_advance ?>" min="0" max="24" required>
                                            <span class="input-group-text bg-light fw-semibold">giờ trước lịch hẹn</span>
                                        </div>
                                        <div class="form-text">
                                            Ví dụ cài là <strong>1 giờ</strong>: Nếu hiện tại là 09:00, khách chỉ có thể đặt khung giờ từ 10:00 trở đi trong ngày hôm nay. Tránh tình trạng khách đặt sát giờ thợ không kịp chuẩn bị.
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Số Ngày Cho Phép Đặt Trước Tối Đa <span class="text-danger">*</span></label>
                                        <div class="input-group" style="max-width: 320px;">
                                            <input type="number" name="max_booking_advance_days" class="form-control form-control-lg" 
                                                   value="<?= $val_max_advance ?>" min="1" max="90" required>
                                            <span class="input-group-text bg-light fw-semibold">ngày tính từ hôm nay</span>
                                        </div>
                                        <div class="form-text">
                                            Giới hạn khách chỉ được chọn lịch trong vòng <strong><?= $val_max_advance ?> ngày</strong> tới. Không cho phép đặt quá xa để tránh quên lịch.
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Thời Gian Giới Hạn Tự Hủy Lịch Trực Tuyến <span class="text-danger">*</span></label>
                                        <div class="input-group" style="max-width: 320px;">
                                            <input type="number" name="cancel_limit_hours" class="form-control form-control-lg" 
                                                   value="<?= $val_cancel_limit ?>" min="0" max="48" required>
                                            <span class="input-group-text bg-light fw-semibold">tiếng (giờ) trước lịch hẹn</span>
                                        </div>
                                        <div class="form-text">
                                            Khách hàng chỉ được bấm nút "Hủy Lịch" trên website nếu còn cách giờ hẹn ít nhất <strong><?= $val_cancel_limit ?> tiếng</strong>. Nếu ít hơn thời gian này, hệ thống sẽ yêu cầu khách gọi trực tiếp Hotline để tiệm sắp xếp lại nhân sự.
                                        </div>
                                    </div>

                                    <!-- Hộp chính sách áp dụng -->
                                    <div class="alert alert-info border-0 p-3 mb-4">
                                        <div class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1"></i> Chính sách đang được áp dụng trên Website:</div>
                                        <ul class="mb-0 ps-3 small">
                                            <li>Đặt trước tối thiểu: <strong><?= $val_min_advance ?> giờ</strong></li>
                                            <li>Đặt lịch xa nhất: <strong><?= $val_max_advance ?> ngày</strong></li>
                                            <li>Quy định tự hủy lịch online: <strong>Trước <?= $val_cancel_limit ?> giờ</strong> (bằng <?= $val_cancel_limit * 60 ?> phút)</li>
                                        </ul>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg fw-semibold shadow-sm">
                                        <i class="bi bi-save me-1"></i> Lưu Quy Tắc Đặt / Hủy
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- ========================================================================= -->
                    <!-- TAB 3: THÔNG TIN TIỆM & THƯƠNG HIỆU (F8.3) -->
                    <!-- ========================================================================= -->
                    <div class="tab-pane fade <?= ($active_tab === 'branding') ? 'show active' : '' ?>" id="tab-branding" role="tabpanel">
                        <div class="card settings-card bg-white">
                            <div class="card-header bg-white py-3 border-bottom">
                                <h5 class="fw-bold mb-0 text-dark">
                                    <i class="bi bi-shop text-primary me-2"></i>Thông Tin Cửa Hàng & Thương Hiệu (F8.3)
                                </h5>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" action="settings.php?tab=branding" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="save_branding">

                                    <div class="row g-3 mb-3">
                                        <div class="col-md-7">
                                            <label class="form-label fw-bold">Tên Thương Hiệu Salon / Spa <span class="text-danger">*</span></label>
                                            <input type="text" name="salon_name" class="form-control form-control-lg" 
                                                   value="<?= htmlspecialchars($val_salon_name) ?>" required>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label fw-bold">Hotline Tư Vấn & Đặt Lịch <span class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-telephone"></i></span>
                                                <input type="text" name="salon_hotline" class="form-control form-control-lg" 
                                                       value="<?= htmlspecialchars($val_salon_hotline) ?>" required>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row g-3 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Khẩu Hiệu / Slogan Thương Hiệu</label>
                                            <input type="text" name="salon_slogan" class="form-control" 
                                                   value="<?= htmlspecialchars($val_salon_slogan) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Địa Chỉ Email Tiếp Nhận</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                                <input type="email" name="salon_email" class="form-control" 
                                                       value="<?= htmlspecialchars($val_salon_email) ?>">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Địa Chỉ Cơ Sở Salon</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="bi bi-geo-alt"></i></span>
                                            <input type="text" name="salon_address" class="form-control" 
                                                   value="<?= htmlspecialchars($val_salon_address) ?>" placeholder="Số nhà, Tên đường, Quận/Huyện, Tỉnh/TP">
                                        </div>
                                    </div>

                                    <div class="row g-3 mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Fanpage Facebook</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-facebook text-primary"></i></span>
                                                <input type="url" name="salon_facebook" class="form-control" 
                                                       value="<?= htmlspecialchars($val_salon_fb) ?>" placeholder="https://facebook.com/...">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Zalo Hotline</label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light"><i class="bi bi-chat-dots-fill text-info"></i></span>
                                                <input type="text" name="salon_zalo" class="form-control" 
                                                       value="<?= htmlspecialchars($val_salon_zalo) ?>" placeholder="https://zalo.me/... hoặc SĐT">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label fw-bold">Link Google Maps (Vị trí tiệm)</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light"><i class="bi bi-map"></i></span>
                                            <input type="text" name="salon_google_maps" class="form-control" 
                                                   value="<?= htmlspecialchars($val_salon_maps) ?>" placeholder="https://maps.google.com/...">
                                        </div>
                                    </div>

                                    <!-- Upload Logo & Banner -->
                                    <div class="row g-4 mb-4 pt-3 border-top">
                                        <!-- CỘT LOGO THƯƠNG HIỆU -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Logo Thương Hiệu</label>
                                            <input type="hidden" name="remove_salon_logo" id="input_remove_logo" value="0">
                                            <div class="d-flex align-items-center gap-3">
                                                <div id="logo_preview_container">
                                                    <?php if (!empty($val_salon_logo) && file_exists(__DIR__ . '/../' . $val_salon_logo)): ?>
                                                        <img src="../<?= htmlspecialchars($val_salon_logo) ?>" class="preview-img-box" id="logo_img_preview" alt="Logo">
                                                    <?php else: ?>
                                                        <div class="preview-img-box d-flex align-items-center justify-content-center text-muted small text-center" id="logo_placeholder">
                                                            💈 Chưa có logo
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <input type="file" name="salon_logo" id="input_file_logo" class="form-control form-control-sm mb-2" accept="image/*">
                                                    <div class="text-muted small mb-2">Hỗ trợ PNG, JPG, WEBP, SVG (tối đa 2MB).</div>
                                                    <div class="d-flex gap-2">
                                                        <?php if (!empty($val_salon_logo)): ?>
                                                            <button type="button" class="btn btn-outline-danger btn-sm" id="btn_remove_logo" title="Xóa logo này về trống trơn">
                                                                <i class="bi bi-trash me-1"></i> Xóa logo (về trống)
                                                            </button>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btn_undo_logo" title="Khôi phục lại logo cũ">
                                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Hoàn tác
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- CỘT BANNER TRANG CHỦ -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Banner Trang Chủ</label>
                                            <input type="hidden" name="remove_salon_banner" id="input_remove_banner" value="0">
                                            <div class="d-flex align-items-center gap-3">
                                                <div id="banner_preview_container">
                                                    <?php if (!empty($val_salon_banner) && file_exists(__DIR__ . '/../' . $val_salon_banner)): ?>
                                                        <img src="../<?= htmlspecialchars($val_salon_banner) ?>" class="preview-img-box" id="banner_img_preview" alt="Banner">
                                                    <?php else: ?>
                                                        <div class="preview-img-box d-flex align-items-center justify-content-center text-muted small text-center" id="banner_placeholder">
                                                            🖼️ Chưa có banner
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <input type="file" name="salon_banner" id="input_file_banner" class="form-control form-control-sm mb-2" accept="image/*">
                                                    <div class="text-muted small mb-2">Ảnh bìa ngang (khuyên dùng tỷ lệ 16:9).</div>
                                                    <div class="d-flex gap-2">
                                                        <?php if (!empty($val_salon_banner)): ?>
                                                            <button type="button" class="btn btn-outline-danger btn-sm" id="btn_remove_banner" title="Xóa banner này về trống trơn">
                                                                <i class="bi bi-trash me-1"></i> Xóa banner (về trống)
                                                            </button>
                                                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btn_undo_banner" title="Khôi phục lại banner cũ">
                                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Hoàn tác
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-lg fw-semibold shadow-sm">
                                        <i class="bi bi-save me-1"></i> Lưu Thông Tin Thương Hiệu
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

        </div>

    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Realtime Notifications Chime JS (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

    <script>
        // Tự động tính toán và hiển thị các khung giờ theo giờ mở, đóng cửa và slot duration
        function renderSlotPreview() {
            const openVal = document.getElementById('input_open_time').value;
            const closeVal = document.getElementById('input_close_time').value;
            const duration = parseInt(document.getElementById('input_slot_duration').value) || 30;

            const container = document.getElementById('slotPreviewContainer');
            const countBadge = document.getElementById('previewSlotCount');

            if (!openVal || !closeVal) return;

            const [openH, openM] = openVal.split(':').map(Number);
            const [closeH, closeM] = closeVal.split(':').map(Number);

            const startMinutes = openH * 60 + openM;
            const endMinutes = closeH * 60 + closeM;

            if (startMinutes >= endMinutes) {
                container.innerHTML = '<span class="text-danger small">Giờ mở cửa phải trước giờ đóng cửa!</span>';
                countBadge.textContent = '0 khung giờ';
                return;
            }

            let html = '';
            let count = 0;
            for (let m = startMinutes; m < endMinutes; m += duration) {
                const h = Math.floor(m / 60);
                const min = m % 60;
                const timeStr = String(h).padStart(2, '0') + ':' + String(min).padStart(2, '0');
                html += `<span class="preview-slot-badge"><i class="bi bi-clock me-1"></i>${timeStr}</span>`;
                count++;
            }

            container.innerHTML = html;
            countBadge.textContent = `${count} khung giờ khả dụng`;
        }

        // Chạy lần đầu khi trang load
        document.addEventListener('DOMContentLoaded', function() {
            renderSlotPreview();

            // Khởi tạo Quản lý ảnh Logo
            const origLogo = <?= (!empty($val_salon_logo) && file_exists(__DIR__ . '/../' . $val_salon_logo)) ? json_encode('../' . $val_salon_logo) : 'null' ?>;
            setupImageManager('input_file_logo', 'logo_preview_container', 'btn_remove_logo', 'btn_undo_logo', 'input_remove_logo', '❌ Sẽ xóa logo<br>(về trống trơn)', origLogo);

            // Khởi tạo Quản lý ảnh Banner
            const origBanner = <?= (!empty($val_salon_banner) && file_exists(__DIR__ . '/../' . $val_salon_banner)) ? json_encode('../' . $val_salon_banner) : 'null' ?>;
            setupImageManager('input_file_banner', 'banner_preview_container', 'btn_remove_banner', 'btn_undo_banner', 'input_remove_banner', '❌ Sẽ xóa banner<br>(về trống trơn)', origBanner);
        });

        // XỬ LÝ LIVE PREVIEW & XÓA LOGO / BANNER VỀ TRỐNG TRƠN
        function setupImageManager(inputId, containerId, removeBtnId, undoBtnId, hiddenRemoveId, placeholderText, originalSrc) {
            const fileInput    = document.getElementById(inputId);
            const container    = document.getElementById(containerId);
            const removeBtn    = document.getElementById(removeBtnId);
            const undoBtn      = document.getElementById(undoBtnId);
            const hiddenRemove = document.getElementById(hiddenRemoveId);

            if (!fileInput || !container) return;

            // 1. Xem trước ảnh mới ngay khi vừa chọn tệp (Live Preview)
            fileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        container.innerHTML = `<img src="${e.target.result}" class="preview-img-box border-primary" style="box-shadow: 0 0 10px rgba(13,110,253,0.3);" alt="Preview">`;
                    };
                    reader.readAsDataURL(this.files[0]);
                    hiddenRemove.value = '0';
                    if (undoBtn) undoBtn.classList.add('d-none');
                    if (removeBtn) removeBtn.classList.remove('d-none');
                }
            });

            // 2. Bấm nút Xóa ảnh về trống trơn
            if (removeBtn) {
                removeBtn.addEventListener('click', function() {
                    fileInput.value = '';
                    hiddenRemove.value = '1';
                    container.innerHTML = `<div class="preview-img-box d-flex align-items-center justify-content-center text-danger small text-center fw-semibold border-danger bg-danger-subtle p-2">${placeholderText}</div>`;
                    removeBtn.classList.add('d-none');
                    if (undoBtn) undoBtn.classList.remove('d-none');
                });
            }

            // 3. Bấm nút Hoàn tác nếu đổi ý không xóa nữa
            if (undoBtn) {
                undoBtn.addEventListener('click', function() {
                    hiddenRemove.value = '0';
                    fileInput.value = '';
                    if (originalSrc) {
                        container.innerHTML = `<img src="${originalSrc}" class="preview-img-box" alt="Original">`;
                    } else {
                        container.innerHTML = `<div class="preview-img-box d-flex align-items-center justify-content-center text-muted small text-center">Chưa có ảnh</div>`;
                    }
                    undoBtn.classList.add('d-none');
                    if (removeBtn) removeBtn.classList.remove('d-none');
                });
            }
        }
    </script>
</body>
</html>
