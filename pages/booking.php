<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/booking_conflict.php';

$success_msg = '';
$error_msg = '';
$demo_payment_token = '';
$demo_payment_amount = 0;
$last_booked_id = 0;

$customer_name    = '';
$customer_phone   = '';
$customer_email   = '';
$appointment_date = date('Y-m-d');
$appointment_time = '';
$note             = '';
$selected_service_ids = [];
$selected_staff_id   = isset($_GET['staff_id']) ? (int)$_GET['staff_id'] : 0;

// Tự động điền thông tin nếu khách hàng đã đăng nhập tài khoản (F5.1, F5.2)
if (isset($_SESSION['user_id']) && empty($_POST)) {
    $customer_name  = $_SESSION['full_name'] ?? '';
    $customer_phone = $_SESSION['phone'] ?? '';
    $customer_email = $_SESSION['email'] ?? '';
} elseif (empty($_POST) && !empty($_GET['phone'])) {
    $customer_phone = trim($_GET['phone']);
}

// Cấu hình vận hành & thương hiệu (M8 - F8.1, F8.2, F8.3)
$cfg_open_time     = get_setting($pdo, 'open_time', '08:00');
$cfg_close_time    = get_setting($pdo, 'close_time', '21:00');
$cfg_slot_duration = (int)get_setting($pdo, 'slot_duration', '30');
$cfg_closed_days   = get_setting($pdo, 'closed_days', 'none');
$cfg_holidays_raw  = get_setting($pdo, 'holiday_dates', '');
$cfg_holidays      = $cfg_holidays_raw !== '' ? preg_split('/[\s,;]+/', $cfg_holidays_raw, -1, PREG_SPLIT_NO_EMPTY) : [];
$cfg_min_advance   = (int)get_setting($pdo, 'min_booking_advance_hours', '1');
$cfg_max_advance   = (int)get_setting($pdo, 'max_booking_advance_days', '30');
$cfg_salon_name    = get_salon_name($pdo);
$cfg_salon_slogan  = get_setting($pdo, 'salon_slogan', 'Chăm sóc vẻ đẹp của bạn mỗi ngày.');
$cfg_salon_hotline = get_setting($pdo, 'salon_hotline', '0900 000 000');
$cfg_salon_address = get_setting($pdo, 'salon_address', '');

// Tạo danh sách khung giờ động (F8.1)
$dynamic_slots = [];
$start_ts = strtotime($cfg_open_time);
$end_ts   = strtotime($cfg_close_time);
$step_sec = max(15, $cfg_slot_duration) * 60;
if ($start_ts && $end_ts && $start_ts < $end_ts) {
    for ($t = $start_ts; $t < $end_ts; $t += $step_sec) {
        $dynamic_slots[] = date('H:i', $t);
    }
}
if (empty($dynamic_slots)) {
    $dynamic_slots = ['08:00', '09:00', '10:00', '11:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00'];
}

// Hỗ trợ chọn sẵn dịch vụ từ GET (F2.7 Re-booking hoặc click từ trang Dịch vụ)
if (!empty($_GET['service_ids'])) {
    if (is_array($_GET['service_ids'])) {
        $selected_service_ids = array_map('intval', $_GET['service_ids']);
    } else {
        $selected_service_ids = array_filter(array_map('intval', explode(',', (string)$_GET['service_ids'])));
    }
} elseif (isset($_GET['service_id'])) {
    $selected_service_ids[] = (int)$_GET['service_id'];
}

// 1. Lấy danh sách dịch vụ nhóm theo danh mục (M1, M2)
try {
    $stmt_services = $pdo->query(
        "SELECT s.*, c.name AS category_name, c.icon AS category_icon 
         FROM services s 
         LEFT JOIN categories c ON s.category_id = c.id 
         WHERE s.status = 1 
         ORDER BY COALESCE(c.id, 999) ASC, s.id ASC"
    );
    $services_raw = $stmt_services->fetchAll();
    
    // Nhóm dịch vụ theo category
    $grouped_services = [];
    foreach ($services_raw as $s) {
        $cat_title = !empty($s['category_name']) ? ($s['category_icon'] . ' ' . $s['category_name']) : '✨ Dịch Vụ Khác';
        $grouped_services[$cat_title][] = $s;
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $grouped_services = [];
}

// 2. Lấy danh sách nhân viên đang hoạt động
try {
    $stmt_staff = $pdo->query("SELECT id, full_name, position FROM staff WHERE status = 1 ORDER BY id ASC");
    $staff_list = $stmt_staff->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $staff_list = [];
}

// 3. XỬ LÝ ĐẶT LỊCH HẸN (POST) (F2.1 -> F2.5)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customer_name        = trim($_POST['customer_name'] ?? '');
    $customer_phone       = trim($_POST['customer_phone'] ?? '');
    $customer_email       = trim($_POST['customer_email'] ?? '');
    $appointment_date     = trim($_POST['appointment_date'] ?? '');
    $appointment_time     = trim($_POST['appointment_time'] ?? '');
    $staff_id             = isset($_POST['staff_id']) ? (int)$_POST['staff_id'] : 0;
    $selected_service_ids = isset($_POST['service_ids']) && is_array($_POST['service_ids']) ? array_map('intval', $_POST['service_ids']) : [];
    $note                 = trim($_POST['note'] ?? '');

    $selected_staff_id = $staff_id;

    // VALIDATION
    if (empty($customer_name) || empty($customer_phone) || empty($appointment_date) || empty($appointment_time)) {
        $error_msg = 'Vui lòng điền đầy đủ Họ tên, Số điện thoại, Ngày và Giờ hẹn.';
    } elseif (!preg_match('/^0[35789][0-9]{8}$/', $customer_phone)) {
        $error_msg = 'Số điện thoại không hợp lệ. Vui lòng nhập đúng 10 chữ số bắt đầu bằng số 0 (VD: 0912345678).';
    } elseif (empty($selected_service_ids)) {
        $error_msg = 'Vui lòng chọn ít nhất 1 dịch vụ làm đẹp bạn muốn thực hiện.';
    } elseif (strtotime($appointment_date) < strtotime(date('Y-m-d'))) {
        $error_msg = 'Ngày đặt lịch không thể ở trong quá khứ. Vui lòng chọn ngày từ hôm nay trở đi.';
    } elseif (strtotime($appointment_date) > strtotime(date('Y-m-d', strtotime("+$cfg_max_advance days")))) {
        $error_msg = "Salon chỉ nhận đặt trước tối đa $cfg_max_advance ngày. Vui lòng chọn ngày trước hoặc trong ngày " . date('d/m/Y', strtotime("+$cfg_max_advance days")) . ".";
    } elseif ($cfg_closed_days !== 'none' && strtolower(date('l', strtotime($appointment_date))) === strtolower($cfg_closed_days)) {
        $error_msg = "Salon tạm nghỉ phục vụ vào ngày $cfg_closed_days hằng tuần theo quy định vận hành. Vui lòng chọn ngày khác!";
    } elseif (in_array($appointment_date, $cfg_holidays, true)) {
        $error_msg = "Salon tạm đóng cửa vào ngày " . date('d/m/Y', strtotime($appointment_date)) . " theo lịch nghỉ lễ/đột xuất của tiệm. Vui lòng chọn ngày khác!";
    } elseif (strtotime($appointment_date . ' ' . $appointment_time) <= time()) {
        $error_msg = "Khung giờ $appointment_time ngày " . date('d/m/Y', strtotime($appointment_date)) . " đã qua so với thời điểm hiện tại (" . date('H:i') . "). Vui lòng chọn khung giờ khác!";
    } elseif (strtotime($appointment_date . ' ' . $appointment_time) < (time() + ($cfg_min_advance * 3600))) {
        $min_valid_time = date('H:i', time() + ($cfg_min_advance * 3600));
        $error_msg = "Vui lòng đặt lịch trước tối thiểu $cfg_min_advance tiếng! (Hiện tại là " . date('H:i') . ", quý khách vui lòng chọn khung giờ từ $min_valid_time trở đi để salon kịp chuẩn bị tiếp đón chu đáo).";
    } else {
        // KIỂM TRA DANH SÁCH ĐEN (BLACKLIST - F5.5)
        $stmt_bl = $pdo->prepare("SELECT reason FROM customer_blacklist WHERE phone = :phone LIMIT 1");
        $stmt_bl->execute([':phone' => $customer_phone]);
        $blacklisted = $stmt_bl->fetch();

        if ($blacklisted) {
            $reason_txt = !empty($blacklisted['reason']) ? ' (' . htmlspecialchars($blacklisted['reason']) . ')' : '';
            $error_msg = 'Số điện thoại <strong>' . htmlspecialchars($customer_phone) . '</strong> hiện đang bị tạm khóa đặt lịch trực tuyến' . $reason_txt . '. Vui lòng liên hệ trực tiếp Hotline của Salon để được hỗ trợ!';
        } else {
            // Lấy thông tin các dịch vụ được chọn từ CSDL để tính tổng tiền & thời gian chính xác
            $placeholders = str_repeat('?,', count($selected_service_ids) - 1) . '?';
            $stmt_chosen = $pdo->prepare("SELECT id, name, price, duration FROM services WHERE id IN ($placeholders) AND status = 1");
            $stmt_chosen->execute($selected_service_ids);
            $chosen_services = $stmt_chosen->fetchAll();

            if (empty($chosen_services)) {
                $error_msg = 'Các dịch vụ bạn chọn hiện không khả dụng. Vui lòng thử lại.';
            } else {
            $total_price = 0;
            $total_duration = 0;
            foreach ($chosen_services as $cs) {
                $total_price += (float)$cs['price'];
                $total_duration += (int)$cs['duration'];
            }

            // XỬ LÝ CHỌN THỢ (F2.3 & F2.4)
            // Nếu khách chọn "0" (Tự động sắp xếp thợ):
            $assigned_staff_id = $staff_id;
            
            try {
                // BẮT ĐẦU DATABASE TRANSACTION (ACID) + KHÓA DÒNG SELECT ... FOR UPDATE (#8) & GIAO THOA KHOẢNG GIỜ (#11)
                $pdo->beginTransaction();

                $slot_check = lock_and_validate_booking_slot(
                    $pdo,
                    $assigned_staff_id,
                    $appointment_date,
                    $appointment_time,
                    $total_duration
                );

                if (!$slot_check['ok']) {
                    $pdo->rollBack();
                    $error_msg = htmlspecialchars($slot_check['message'], ENT_QUOTES, 'UTF-8');
                } else {
                    $assigned_staff_id = (int)$slot_check['staff_id'];
                }

                // Nếu không có lỗi xung đột, tiến hành ghi vào CSDL
                if (empty($error_msg)) {
                    // Xác định user_id nếu khách đã đăng nhập hoặc có tài khoản thành viên khớp SĐT
                    $booking_user_id = null;
                    if (isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'customer')) {
                        $booking_user_id = (int)$_SESSION['user_id'];
                    } else {
                        $u_lookup = $pdo->prepare("SELECT id FROM users WHERE phone = :phone AND role = 'customer' LIMIT 1");
                        $u_lookup->execute([':phone' => $customer_phone]);
                        $matched_uid = $u_lookup->fetchColumn();
                        if ($matched_uid) {
                            $booking_user_id = (int)$matched_uid;
                        }
                    }

                    // 1. Chèn vào bảng `appointments`
                    $primary_service_id = $chosen_services[0]['id'];
                    $insert_app_sql = "INSERT INTO appointments 
                        (user_id, customer_name, customer_phone, customer_email, service_id, total_price, total_duration, staff_id, appointment_date, appointment_time, status, note, is_walkin) 
                        VALUES 
                        (:user_id, :name, :phone, :email, :service_id, :total_price, :total_duration, :staff_id, :app_date, :app_time, 'pending', :note, 0)";
                    $insert_stmt = $pdo->prepare($insert_app_sql);
                    $insert_stmt->execute([
                        ':user_id'        => $booking_user_id,
                        ':name'           => $customer_name,
                        ':phone'          => $customer_phone,
                        ':email'          => !empty($customer_email) ? $customer_email : null,
                        ':service_id'     => $primary_service_id,
                        ':total_price'    => $total_price,
                        ':total_duration' => $total_duration,
                        ':staff_id'       => $assigned_staff_id > 0 ? $assigned_staff_id : null,
                        ':app_date'       => $appointment_date,
                        ':app_time'       => normalize_booking_time($appointment_time),
                        ':note'           => !empty($note) ? $note : null
                    ]);

                    $new_app_id = $pdo->lastInsertId();
                    $demo_payment_token = bin2hex(random_bytes(32));

                    // 2. Chèn từng dịch vụ vào bảng `appointment_services` (F2.1)
                    $insert_item_sql = "INSERT INTO appointment_services (appointment_id, service_id, price, duration) VALUES (:app_id, :srv_id, :price, :dur)";
                    $item_stmt = $pdo->prepare($insert_item_sql);
                    foreach ($chosen_services as $cs) {
                        $item_stmt->execute([
                            ':app_id' => $new_app_id,
                            ':srv_id' => $cs['id'],
                            ':price'  => $cs['price'],
                            ':dur'    => $cs['duration']
                        ]);
                    }

                    $payment_stmt = $pdo->prepare(
                        "INSERT INTO demo_payments (appointment_id, token_hash) VALUES (:app_id, :token_hash)"
                    );
                    $payment_stmt->execute([
                        ':app_id' => $new_app_id,
                        ':token_hash' => hash('sha256', $demo_payment_token)
                    ]);

                    // 3. Ghi vết vào bảng `appointment_logs` (Audit Log - F3.7)
                    $log_sql = "INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) 
                                VALUES (:app_id, 'Khách đặt lịch trực tuyến', NULL, 'pending', :by, :log_note)";
                    $log_stmt = $pdo->prepare($log_sql);
                    $log_stmt->execute([
                        ':app_id'   => $new_app_id,
                        ':by'       => $customer_name,
                        ':log_note' => 'Đặt ' . count($chosen_services) . ' dịch vụ. Tổng: ' . number_format($total_price, 0, ',', '.') . ' VNĐ'
                    ]);

                    // COMMIT TRANSACTION
                    $pdo->commit();
                    $demo_payment_amount = $total_price;
                    $last_booked_id = (int)$new_app_id;

                    // Lưu phiên xác minh cho đơn vừa đặt để khách tra cứu 1-click không lộ SĐT qua URL
                    if (!isset($_SESSION['guest_verified_appointments']) || !is_array($_SESSION['guest_verified_appointments'])) {
                        $_SESSION['guest_verified_appointments'] = [];
                    }
                    $_SESSION['guest_verified_appointments'][$last_booked_id] = $customer_phone;

                    $success_msg = "🎉 Đặt lịch hẹn thành công! Mã đơn của bạn là <strong>#$last_booked_id</strong> (hãy lưu mã đơn này cùng SĐT <strong>" . htmlspecialchars($customer_phone) . "</strong> để tra cứu hoặc hủy lịch khi cần). Tổng chi phí: <strong>" . number_format($total_price, 0, ',', '.') . " VNĐ</strong> (" . $total_duration . " phút).";

                    // Reset form
                    $customer_name = $customer_phone = $customer_email = $note = '';
                    $selected_service_ids = [];
                    $selected_staff_id = 0;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log($e->getMessage());
                $error_msg = 'Có lỗi xảy ra khi lưu lịch hẹn. Vui lòng thử lại sau: ' . $e->getMessage();
            }
        }
    }
}
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đặt Lịch Hẹn Trực Tuyến - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">

    <style>
        .service-select-card {
            border: 2px solid rgba(176, 125, 56, 0.24);
            border-radius: 12px;
            padding: 12px 16px;
            cursor: pointer;
            transition: all 0.2s ease;
            background-color: #FFFBF6;
        }
        .service-select-card:hover {
            border-color: #B07D38;
            background-color: #F9F0E3;
        }
        .service-select-card.selected {
            border-color: #B07D38;
            background-color: #F7ECDC;
        }
        .booking-summary-card {
            position: sticky;
            top: 90px;
            border-radius: 16px;
            border: 1px solid rgba(176, 125, 56, 0.22);
            box-shadow: 0 10px 30px rgba(58, 35, 23, 0.08);
        }
        .category-header {
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #7C685B;
            font-weight: 700;
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'booking';
    require __DIR__ . '/../includes/navbar.php';
    ?>


    <!-- HEADER -->
    <section class="page-header py-4 bg-light text-center border-bottom">
        <div class="container">
            <p class="text-primary fw-bold mb-1"><i class="bi bi-calendar-check me-1"></i> ĐẶT LỊCH NHANH CHÓNG</p>
            <h1 class="fw-bold">Phiếu Đăng Ký Lịch Hẹn</h1>
            <p class="text-muted col-lg-6 mx-auto mb-0">
                Chọn một hoặc nhiều dịch vụ yêu thích, chọn chuyên viên và khung giờ để được tiếp đón chu đáo nhất.
            </p>
        </div>
    </section>


    <!-- FORM ĐẶT LỊCH (MÔ-ĐUN M2: F2.1 ➔ F2.5) -->
    <section class="section-padding py-5">
        <div class="container">

            <?php if (!empty($success_msg)): ?>
                <div class="alert alert-success alert-dismissible fade show p-4 shadow-sm mb-4" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-check-circle-fill display-5 text-success me-3"></i>
                        <div>
                            <h4 class="alert-heading fw-bold mb-1">Đặt lịch thành công!</h4>
                            <p class="mb-0"><?= $success_msg ?></p>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top d-flex gap-2">
                        <a href="my_appointments.php<?= $last_booked_id > 0 ? '?verified_order=' . (int)$last_booked_id : '' ?>" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-search me-1"></i> Tra cứu trạng thái đơn này
                        </a>
                        <a href="booking.php" class="btn btn-sm btn-success">Đặt thêm lịch khác</a>
                    </div>
                </div>
                <?php if ($demo_payment_token !== ''): ?>
                    <?php
                    // Lấy đúng cổng & thư mục gốc thực tế mà trang đang chạy (không hardcode :8000)
                    $req_scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $req_port   = (int)($_SERVER['SERVER_PORT'] ?? 80);
                    $port_part  = (($req_scheme === 'http' && $req_port === 80) || ($req_scheme === 'https' && $req_port === 443)) ? '' : ':' . $req_port;
                    $app_root   = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/pages/booking.php'))), '/') . '/';
                    $lan_ip = gethostbyname(gethostname());
                    $is_valid_lan = (!empty($lan_ip) && $lan_ip !== '127.0.0.1' && !str_starts_with($lan_ip, '169.254.'));
                    $default_phone_url = $req_scheme . '://' . ($is_valid_lan ? $lan_ip : 'localhost') . $port_part . $app_root;
                    ?>
                    <div class="card border-primary mt-4 shadow-sm">
                        <div class="card-body text-center p-4">
                            <span class="badge text-bg-warning mb-2">CHẾ ĐỘ MÔ PHỎNG (DEMO PAYMENT)</span>
                            <h4 class="fw-bold mb-1">Xác Nhận Thanh Toán Đặt Lịch (Demo)</h4>
                            <p class="text-muted mb-1">Mã lịch hẹn: <strong class="text-primary">#<?= htmlspecialchars((string)$new_app_id, ENT_QUOTES, 'UTF-8') ?></strong></p>
                            <p class="fs-3 fw-bold text-success mb-3"><?= number_format((float)$demo_payment_amount, 0, ',', '.') ?> VNĐ</p>

                            <!-- Nút Xác Nhận Nhanh 1-Click trên máy tính -->
                            <div class="mb-4">
                                <a id="demoPaymentOpenLink" class="btn btn-success btn-lg px-4 fw-bold shadow" href="#" target="_blank" rel="noopener">
                                    <i class="bi bi-check-circle-fill me-2"></i> Xác Nhận Thanh Toán Demo Ngay (1-Click)
                                </a>
                                <div class="form-text mt-2 text-muted">
                                    💡 <strong>Khuyên dùng:</strong> Bấm nút trên để xác nhận thanh toán trực tiếp ngay trên máy tính mà không cần cầm điện thoại quét.
                                </div>
                            </div>

                            <div class="card bg-light border p-3 text-center mx-auto" style="max-width: 540px;">
                                <div class="fw-bold text-dark mb-2">
                                    <i class="bi bi-qr-code-scan me-1 text-primary"></i>Hoặc Quét Mã Bằng Điện Thoại (Nếu muốn thử):
                                </div>

                                <div id="demoPaymentQr" class="d-flex justify-content-center my-2" role="img" aria-label="Mã QR thanh toán demo"></div>

                                <!-- Địa chỉ mạng LAN tự động phát hiện thay vì localhost -->
                                <div class="text-start mt-3">
                                    <label for="demoPaymentBaseUrl" class="form-label fw-semibold small mb-1">
                                        Địa chỉ mạng Wi-Fi (Tự động phát hiện IP máy tính thay cho <code>localhost</code>):
                                    </label>
                                    <div class="input-group input-group-sm">
                                        <input type="url" id="demoPaymentBaseUrl" class="form-control" value="<?= htmlspecialchars($default_phone_url) ?>" placeholder="http://192.168.1.x:8000/">
                                        <button type="button" id="demoPaymentUpdateQr" class="btn btn-outline-primary">Tạo lại QR</button>
                                    </div>
                                    <div class="small text-muted mt-2">
                                        <i class="bi bi-info-circle me-1"></i>Điện thoại và máy tính cần <strong>kết nối chung một mạng Wi-Fi</strong>. Điện thoại không thể vào được chữ <code>localhost</code> vì <code>localhost</code> chỉ có nghĩa là chính máy tính này.
                                    </div>
                                    <div id="demoPaymentAddressMessage" class="small mt-2" aria-live="polite"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($error_msg)): ?>
                <div class="alert alert-danger alert-dismissible fade show p-3 shadow-sm mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <strong>Không thể đặt lịch:</strong> <?= htmlspecialchars($error_msg) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="booking.php" id="bookingForm">
                <div class="row g-4">

                    <!-- CỘT TRÁI: CHỌN DỊCH VỤ, THỜI GIAN, THỢ & THÔNG TIN -->
                    <div class="col-lg-8">

                        <!-- BƯỚC 1: CHỌN NHIỀU DỊCH VỤ (F2.1) -->
                        <div class="card border-0 shadow-sm p-4 mb-4 rounded-3">
                            <h5 class="fw-bold text-dark mb-3">
                                <span class="badge bg-primary rounded-circle me-2">1</span> Chọn dịch vụ làm đẹp (Có thể chọn nhiều) <span class="text-danger">*</span>
                            </h5>
                            <p class="text-muted small mb-3">
                                <i class="bi bi-info-circle me-1"></i> Tích chọn các dịch vụ bạn muốn thực hiện. Hệ thống sẽ tự động tính tổng tiền và tổng thời gian phục vụ.
                            </p>

                            <?php if (empty($grouped_services)): ?>
                                <div class="alert alert-warning">Chưa có dịch vụ nào trong hệ thống.</div>
                            <?php else: ?>
                                <?php foreach ($grouped_services as $cat_title => $srv_list): ?>
                                    <div class="mb-3">
                                        <div class="category-header pb-2 mb-2 border-bottom">
                                            <?= $cat_title ?>
                                        </div>
                                        <div class="row g-2">
                                            <?php foreach ($srv_list as $srv): ?>
                                                <?php $is_checked = in_array((int)$srv['id'], $selected_service_ids, true); ?>
                                                <div class="col-md-6">
                                                    <label class="service-select-card d-flex align-items-center justify-content-between <?= $is_checked ? 'selected' : '' ?>" for="srv_<?= $srv['id'] ?>">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <input 
                                                                type="checkbox" 
                                                                class="form-check-input service-checkbox m-0" 
                                                                name="service_ids[]" 
                                                                value="<?= $srv['id'] ?>" 
                                                                id="srv_<?= $srv['id'] ?>"
                                                                data-name="<?= htmlspecialchars($srv['name']) ?>"
                                                                data-price="<?= (float)$srv['price'] ?>"
                                                                data-duration="<?= (int)$srv['duration'] ?>"
                                                                <?= $is_checked ? 'checked' : '' ?>
                                                            >
                                                            <div>
                                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($srv['name']) ?></div>
                                                                <small class="text-muted"><i class="bi bi-clock me-1"></i><?= (int)$srv['duration'] ?> phút</small>
                                                            </div>
                                                        </div>
                                                        <span class="text-primary fw-bold text-nowrap">
                                                            <?= number_format((float)$srv['price'], 0, ',', '.') ?> đ
                                                        </span>
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- BƯỚC 2: CHỌN NGÀY, GIỜ VÀ CHUYÊN VIÊN (F2.2, F2.3, F8.1) -->
                        <div class="card border-0 shadow-sm p-4 mb-4 rounded-3">
                            <h5 class="fw-bold text-dark mb-2">
                                <span class="badge bg-primary rounded-circle me-2">2</span> Thời gian & Chuyên viên phục vụ
                            </h5>
                            
                            <!-- Thông tin giờ mở cửa từ M8 (F8.1, F8.3) -->
                            <div class="mb-3 p-2 bg-light rounded text-muted small border d-flex flex-wrap align-items-center gap-3">
                                <div><i class="bi bi-clock-history text-primary me-1"></i> Giờ mở cửa: <strong><?= htmlspecialchars($cfg_open_time) ?> - <?= htmlspecialchars($cfg_close_time) ?></strong></div>
                                <div><i class="bi bi-hourglass-split text-warning me-1"></i> Đặt trước tối thiểu: <strong><?= $cfg_min_advance ?> tiếng</strong></div>
                                <div><i class="bi bi-calendar-range text-info me-1"></i> Nhận đặt trước tối đa: <strong><?= $cfg_max_advance ?> ngày</strong></div>
                                <div><i class="bi bi-telephone-fill text-success me-1"></i> Hotline: <strong><?= htmlspecialchars($cfg_salon_hotline) ?></strong></div>
                            </div>

                            <div class="row g-3">
                                <!-- Chọn ngày hẹn -->
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Ngày hẹn <span class="text-danger">*</span></label>
                                    <input 
                                        type="date" 
                                        class="form-control" 
                                        name="appointment_date" 
                                        id="appointmentDate" 
                                        min="<?= date('Y-m-d') ?>" 
                                        max="<?= date('Y-m-d', strtotime("+$cfg_max_advance days")) ?>"
                                        value="<?= htmlspecialchars($appointment_date) ?>" 
                                        required
                                    >
                                </div>

                                <!-- Chọn khung giờ slot động (F2.2, F8.1) -->
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Khung giờ đón khách <span class="text-danger">*</span></label>
                                    <select class="form-select" name="appointment_time" id="appointmentTime" required>
                                        <option value="">-- Chọn khung giờ --</option>
                                        <?php foreach ($dynamic_slots as $slot): ?>
                                            <option value="<?= $slot ?>" <?= $appointment_time === $slot ? 'selected' : '' ?>>
                                                <?= $slot ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Chọn Thợ / Nhân viên (F2.3) -->
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Chuyên viên / Thợ</label>
                                    <select class="form-select" name="staff_id" id="staffSelect">
                                        <option value="0" <?= $selected_staff_id === 0 ? 'selected' : '' ?>>
                                            ⭐ Hệ thống tự động sắp xếp
                                        </option>
                                        <?php foreach ($staff_list as $st): ?>
                                            <option value="<?= $st['id'] ?>" <?= $selected_staff_id === (int)$st['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- BƯỚC 3: THÔNG TIN KHÁCH HÀNG (F2.5) -->
                        <div class="card border-0 shadow-sm p-4 mb-4 rounded-3">
                            <h5 class="fw-bold text-dark mb-3">
                                <span class="badge bg-primary rounded-circle me-2">3</span> Thông tin liên hệ của bạn
                            </h5>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Họ và tên <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="customer_name" placeholder="Nguyễn Văn A" value="<?= htmlspecialchars($customer_name) ?>" required>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Số điện thoại <span class="text-danger">*</span></label>
                                    <input type="tel" class="form-control" name="customer_phone" placeholder="0901234567" 
                                           value="<?= htmlspecialchars($customer_phone) ?>" 
                                           pattern="0[3|5|7|8|9][0-9]{8}" maxlength="10" minlength="10"
                                           title="Vui lòng nhập đúng 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09"
                                           oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                                    <small class="text-muted">Nhập đúng 10 chữ số (VD: 0901234567) để tra cứu trạng thái lịch hẹn.</small>
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-bold">Email (Nhận thông báo lịch hẹn)</label>
                                    <input type="email" class="form-control" name="customer_email" placeholder="email@example.com" value="<?= htmlspecialchars($customer_email) ?>">
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label fw-bold">Yêu cầu đặc biệt hoặc ghi chú</label>
                                    <textarea class="form-control" name="note" rows="2" placeholder="Ví dụ: Cần cắt kỹ phần mái, da đầu dễ kích ứng..."><?= htmlspecialchars($note) ?></textarea>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- CỘT PHẢI: BẢNG TÓM TẮT PHIẾU ĐẶT (BOOKING SUMMARY - F2.5) -->
                    <div class="col-lg-4">
                        <div class="card booking-summary-card bg-white p-4">
                            <h5 class="fw-bold text-dark pb-3 border-bottom mb-3">
                                <i class="bi bi-receipt text-primary me-2"></i> Tóm tắt phiếu đặt
                            </h5>

                            <!-- Danh sách dịch vụ được chọn -->
                            <div class="mb-3">
                                <small class="text-muted fw-bold d-block mb-2">DỊCH VỤ ĐÃ CHỌN:</small>
                                <div id="summaryServiceList" class="small">
                                    <p class="text-muted fst-italic">Chưa có dịch vụ nào được chọn.</p>
                                </div>
                            </div>

                            <hr>

                            <!-- Tổng thời gian và tổng tiền -->
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted"><i class="bi bi-clock me-1"></i> Tổng thời lượng:</span>
                                <span class="fw-bold text-dark" id="summaryDuration">0 phút</span>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <span class="text-muted"><i class="bi bi-cash-coin me-1"></i> Tổng thanh toán:</span>
                                <span class="fs-4 fw-bold text-primary" id="summaryTotalPrice">0 đ</span>
                            </div>

                            <div class="p-3 bg-light rounded-3 small mb-4">
                                <div class="mb-1">
                                    <i class="bi bi-calendar-event text-primary me-1"></i> <strong>Ngày:</strong> <span id="summaryDate">Hôm nay</span>
                                </div>
                                <div class="mb-1">
                                    <i class="bi bi-clock-history text-primary me-1"></i> <strong>Giờ:</strong> <span id="summaryTime">Chưa chọn</span>
                                </div>
                                <div>
                                    <i class="bi bi-person-badge text-primary me-1"></i> <strong>Thợ:</strong> <span id="summaryStaff">Hệ thống tự sắp xếp</span>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary btn-lg w-100 py-3 fw-bold shadow-sm" id="submitBtn">
                                <i class="bi bi-check2-circle me-1"></i> Xác Nhận Đặt Lịch
                            </button>

                            <p class="text-center text-muted small mt-3 mb-0">
                                <i class="bi bi-shield-check text-success me-1"></i> Bản demo: QR chỉ mô phỏng xác nhận thanh toán, không chuyển tiền thật.
                            </p>
                        </div>
                    </div>

                </div>
            </form>

        </div>
    </section>


    <!-- FOOTER -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>

    <!-- SCRIPT TÍNH TOÁN REALTIME VÀ CẬP NHẬT TÓM TẮT PHIẾU ĐẶT (F2.1 & F2.5) -->
    <script>
        const checkboxes = document.querySelectorAll('.service-checkbox');
        const summaryList = document.getElementById('summaryServiceList');
        const summaryDuration = document.getElementById('summaryDuration');
        const summaryTotalPrice = document.getElementById('summaryTotalPrice');
        const summaryDate = document.getElementById('summaryDate');
        const summaryTime = document.getElementById('summaryTime');
        const summaryStaff = document.getElementById('summaryStaff');

        const inputDate = document.getElementById('appointmentDate');
        const inputTime = document.getElementById('appointmentTime');
        const selectStaff = document.getElementById('staffSelect');

        function formatMoney(amount) {
            return new Intl.NumberFormat('vi-VN').format(amount) + ' đ';
        }

        function updateBookingSummary() {
            let totalMoney = 0;
            let totalMins = 0;
            let selectedItems = [];

            checkboxes.forEach(cb => {
                const card = cb.closest('.service-select-card');
                if (cb.checked) {
                    card.classList.add('selected');
                    const name = cb.dataset.name;
                    const price = parseFloat(cb.dataset.price) || 0;
                    const duration = parseInt(cb.dataset.duration) || 0;

                    totalMoney += price;
                    totalMins += duration;
                    selectedItems.push({ name, price, duration });
                } else {
                    card.classList.remove('selected');
                }
            });

            // Render danh sách tóm tắt
            if (selectedItems.length === 0) {
                summaryList.innerHTML = '<p class="text-muted fst-italic mb-0">Chưa có dịch vụ nào được chọn.</p>';
            } else {
                let html = '<ul class="list-unstyled mb-0">';
                selectedItems.forEach(item => {
                    html += `<li class="d-flex justify-content-between py-1 border-bottom border-light">
                        <span class="text-dark">${item.name} <small class="text-muted">(${item.duration}p)</small></span>
                        <span class="fw-semibold">${formatMoney(item.price)}</span>
                    </li>`;
                });
                html += '</ul>';
                summaryList.innerHTML = html;
            }

            summaryDuration.textContent = totalMins + ' phút';
            summaryTotalPrice.textContent = formatMoney(totalMoney);

            // Cập nhật ngày / giờ / thợ
            if (inputDate.value) {
                const parts = inputDate.value.split('-');
                if (parts.length === 3) {
                    summaryDate.textContent = `${parts[2]}/${parts[1]}/${parts[0]}`;
                }
            }

            summaryTime.textContent = inputTime.value || 'Chưa chọn';

            const staffText = selectStaff.options[selectStaff.selectedIndex].text;
            summaryStaff.textContent = staffText;
        }

        // Gán sự kiện lắng nghe
        checkboxes.forEach(cb => cb.addEventListener('change', updateBookingSummary));
        inputDate.addEventListener('change', updateBookingSummary);
        inputTime.addEventListener('change', updateBookingSummary);
        selectStaff.addEventListener('change', updateBookingSummary);

        // Chạy lần đầu khi trang tải
        document.addEventListener('DOMContentLoaded', updateBookingSummary);
    </script>
    <?php if ($demo_payment_token !== ''): ?>
        <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
        <script>
            (function () {
                const qrContainer = document.getElementById('demoPaymentQr');
                const baseUrlInput = document.getElementById('demoPaymentBaseUrl');
                const addressMessage = document.getElementById('demoPaymentAddressMessage');
                const openLink = document.getElementById('demoPaymentOpenLink');
                // Nếu ô input chưa có giá trị do PHP khởi tạo thì mới fallback về window.location
                if (!baseUrlInput.value || baseUrlInput.value.trim() === '') {
                    const defaultBaseUrl = new URL('../', window.location.href);
                    baseUrlInput.value = defaultBaseUrl.href;
                }

                function renderPaymentQr() {
                    let baseUrl;
                    try {
                        baseUrl = new URL(baseUrlInput.value.trim());
                    } catch (error) {
                        addressMessage.className = 'small mt-2 text-danger';
                        addressMessage.textContent = 'Địa chỉ website chưa hợp lệ. Hãy nhập địa chỉ đầy đủ, ví dụ http://192.168.1.25:8000/.';
                        return;
                    }

                    if (!['http:', 'https:'].includes(baseUrl.protocol)
                        || baseUrl.username
                        || baseUrl.password
                        || baseUrl.search
                        || baseUrl.hash) {
                        addressMessage.className = 'small mt-2 text-danger';
                        addressMessage.textContent = 'Chỉ nhập địa chỉ gốc website, bắt đầu bằng http:// hoặc https://, không thêm thông tin đăng nhập, query hay fragment.';
                        return;
                    }

                    const paymentUrl = new URL('pages/demo_payment.php', baseUrl.href.endsWith('/') ? baseUrl : baseUrl.href + '/');
                    paymentUrl.searchParams.set('token', <?= json_encode($demo_payment_token) ?>);

                    // Nút 1-Click trên máy tính: luôn dùng đúng địa chỉ trang hiện tại (không phụ thuộc IP/cổng nhập cho QR)
                    const localPaymentUrl = new URL('demo_payment.php', window.location.href);
                    localPaymentUrl.searchParams.set('token', <?= json_encode($demo_payment_token) ?>);
                    openLink.href = localPaymentUrl.toString();

                    if (typeof QRCode === 'undefined') {
                        qrContainer.textContent = 'Không tải được bộ tạo QR. Hãy dùng nút “Mở xác nhận demo”.';
                        return;
                    }

                    qrContainer.replaceChildren();
                    new QRCode(qrContainer, {
                        text: paymentUrl.toString(),
                        width: 220,
                        height: 220,
                        correctLevel: QRCode.CorrectLevel.M
                    });

                    const isLocalHost = ['localhost', '127.0.0.1', '::1'].includes(baseUrl.hostname)
                        || baseUrl.hostname.endsWith('.local')
                        || baseUrl.hostname.endsWith('.test');
                    addressMessage.className = 'small mt-2 ' + (isLocalHost ? 'text-warning-emphasis' : 'text-success');
                    addressMessage.textContent = isLocalHost
                        ? 'Địa chỉ hiện tại là tên miền nội bộ trên máy tính này nên điện thoại không truy cập được. Để quét bằng điện thoại, thay bằng IPv4 của máy tính.'
                        : 'Đã cập nhật QR. Hãy đảm bảo điện thoại có thể truy cập địa chỉ này qua mạng.';
                }

                document.getElementById('demoPaymentUpdateQr').addEventListener('click', renderPaymentQr);
                baseUrlInput.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        renderPaymentQr();
                    }
                });
                renderPaymentQr();
            })();
        </script>
    <?php endif; ?>

</body>

</html>
