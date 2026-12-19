<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name   = get_salon_name($pdo);
$cfg_salon_slogan = get_setting($pdo, 'salon_slogan', 'Chăm sóc vẻ đẹp của bạn mỗi ngày.');

// Tạo CSRF token phiên làm việc cho các thao tác hủy lịch / đánh giá
if (empty($_SESSION['my_app_csrf'])) {
    $_SESSION['my_app_csrf'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['my_app_csrf'];

// Xác định trạng thái đăng nhập thành viên khách hàng
$is_logged_customer = (isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'customer'));
$logged_user_id     = $is_logged_customer ? (int)$_SESSION['user_id'] : 0;
$logged_user_phone  = '';
if ($is_logged_customer) {
    try {
        $u_phone_stmt = $pdo->prepare("SELECT phone FROM users WHERE id = :uid LIMIT 1");
        $u_phone_stmt->execute([':uid' => $logged_user_id]);
        $db_u_phone = $u_phone_stmt->fetchColumn();
        $logged_user_phone = is_string($db_u_phone) ? trim($db_u_phone) : trim((string)($_SESSION['phone'] ?? ''));
    } catch (PDOException $e) {
        $logged_user_phone = trim((string)($_SESSION['phone'] ?? ''));
    }
}

if (!isset($_SESSION['guest_verified_appointments']) || !is_array($_SESSION['guest_verified_appointments'])) {
    $_SESSION['guest_verified_appointments'] = [];
}

$phone = '';
$order_code_raw = '';
$order_id = 0;
$lookup_error = '';
$appointments = [];
$searched = false;
$cancel_msg = '';
$cancel_type = 'success';

// Hàm kiểm tra quyền sở hữu 1 lịch hẹn trước khi cho phép hủy hoặc đánh giá
$verify_appointment_ownership = function (PDO $pdo, int $target_id, bool $is_customer, int $uid, string $sess_phone, string $posted_phone): ?array {
    if ($target_id <= 0) {
        return null;
    }
    if ($is_customer && $uid > 0) {
        $stmt = $pdo->prepare(
            "SELECT * FROM appointments
             WHERE id = :id
               AND (user_id = :uid OR (user_id IS NULL AND :p1 <> '' AND customer_phone = :p2))
             LIMIT 1"
        );
        $stmt->execute([
            ':id'  => $target_id,
            ':uid' => $uid,
            ':p1'  => $sess_phone,
            ':p2'  => $sess_phone
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // Khách vãng lai: bắt buộc khớp đúng cặp (Mã đơn + SĐT) đã được xác minh trong phiên
    $verified_phone = $_SESSION['guest_verified_appointments'][$target_id] ?? '';
    if ($verified_phone === '' || $posted_phone === '' || !hash_equals($verified_phone, $posted_phone)) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM appointments WHERE id = :id AND customer_phone = :phone LIMIT 1");
    $stmt->execute([':id' => $target_id, ':phone' => $verified_phone]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
};

// Xử lý input tìm kiếm
if ($is_logged_customer) {
    // Thành viên đăng nhập chỉ được phép xem lịch hẹn của chính mình; hỗ trợ lọc theo mã đơn (tùy chọn)
    $phone = $logged_user_phone;
    $order_code_raw = trim((string)($_POST['order_code'] ?? ($_GET['order_code'] ?? '')));
    $order_id = (int)preg_replace('/[^0-9]/', '', $order_code_raw);
    if (isset($_GET['phone']) && trim((string)$_GET['phone']) !== '' && trim((string)$_GET['phone']) !== $logged_user_phone) {
        $lookup_error = 'Vì lý do bảo mật quyền riêng tư, tài khoản đã đăng nhập chỉ hiển thị lịch hẹn thuộc chính tài khoản của bạn.';
    }
} else {
    // Khách vãng lai (hoặc nhân sự chưa dùng tài khoản customer): bắt buộc cặp SĐT + Mã đơn
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') === 'guest_lookup')) {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $order_code_raw = trim((string)($_POST['order_code'] ?? ''));
        $order_id = (int)preg_replace('/[^0-9]/', '', $order_code_raw);
        $searched = true;
    } elseif (isset($_GET['verified_order'])) {
        $v_id = (int)$_GET['verified_order'];
        if ($v_id > 0 && isset($_SESSION['guest_verified_appointments'][$v_id])) {
            $order_id = $v_id;
            $order_code_raw = (string)$v_id;
            $phone = $_SESSION['guest_verified_appointments'][$v_id];
            $searched = true;
        } else {
            $lookup_error = 'Phiên xác minh đơn hàng đã hết hạn. Vui lòng nhập Số điện thoại và Mã đơn hàng để tra cứu.';
        }
    } elseif (isset($_GET['phone']) && trim((string)$_GET['phone']) !== '') {
        // Chặn truy vấn cũ chỉ truyền ?phone=... qua URL không có mã đơn xác minh
        $phone = trim((string)$_GET['phone']);
        $lookup_error = 'Để bảo vệ quyền riêng tư, không thể tra cứu chỉ bằng Số điện thoại. Vui lòng nhập thêm Mã đơn hàng (VD: #24) để xác minh.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['cancel_appointment', 'submit_review'], true)) {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $order_id = (int)($_POST['appointment_id'] ?? 0);
        $order_code_raw = $order_id > 0 ? (string)$order_id : '';
        $searched = ($order_id > 0 && $phone !== '');
    }
}

// XỬ LÝ KHÁCH HÀNG GỬI / SỬA ĐÁNH GIÁ & CHẤM SAO (M6 - F6.1)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_review') {
    $posted_csrf = (string)($_POST['csrf_token'] ?? '');
    $rev_app_id  = (int)($_POST['appointment_id'] ?? 0);
    $raw_rating  = trim((string)($_POST['rating'] ?? ''));
    $comment     = trim($_POST['comment'] ?? '');

    if (!hash_equals($csrf_token, $posted_csrf)) {
        $cancel_msg  = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
        $cancel_type = 'danger';
    } elseif ($raw_rating === '' || filter_var($raw_rating, FILTER_VALIDATE_INT) === false) {
        $cancel_msg  = 'Số sao đánh giá không hợp lệ. Vui lòng chọn từ 1 đến 5 sao.';
        $cancel_type = 'danger';
    } else {
        $rating = max(1, min(5, (int)$raw_rating));

        try {
            // Xác minh quyền sở hữu đơn và trạng thái đã hoàn thành (completed)
            $owned_app = $verify_appointment_ownership($pdo, $rev_app_id, $is_logged_customer, $logged_user_id, $logged_user_phone, $phone);
            $app_data  = ($owned_app && ($owned_app['status'] ?? '') === 'completed') ? $owned_app : null;

            if ($app_data) {
                $pdo->beginTransaction();

                // Khóa dòng kiểm tra tránh bấm đúp tạo trùng đánh giá cho cùng 1 đơn
                $check_rev = $pdo->prepare("SELECT id, status FROM reviews WHERE appointment_id = :id LIMIT 1 FOR UPDATE");
                $check_rev->execute([':id' => $rev_app_id]);
                $existing_rev = $check_rev->fetch(PDO::FETCH_ASSOC);

                if ($existing_rev) {
                    // Giữ nguyên trạng thái kiểm duyệt hiện tại (nếu Admin đã ẩn -> vẫn giữ hidden)
                    $upd_stmt = $pdo->prepare("UPDATE reviews SET rating = :rating, comment = :comment WHERE id = :id");
                    $upd_stmt->execute([
                        ':rating'  => $rating,
                        ':comment' => !empty($comment) ? $comment : null,
                        ':id'      => (int)$existing_rev['id']
                    ]);

                    if (($existing_rev['status'] ?? '') === 'hidden') {
                        $cancel_msg  = "Đã cập nhật đánh giá của bạn (lưu ý: đánh giá này hiện đang được quản trị viên ẩn công khai).";
                        $cancel_type = 'info';
                    } else {
                        $cancel_msg  = "Đã cập nhật đánh giá của bạn thành công!";
                        $cancel_type = 'success';
                    }
                } else {
                    $ins_stmt = $pdo->prepare("INSERT INTO reviews (appointment_id, customer_name, customer_phone, staff_id, rating, comment, status) VALUES (:app_id, :cust_name, :cust_phone, :staff_id, :rating, :comment, 'approved')");
                    $ins_stmt->execute([
                        ':app_id'     => $rev_app_id,
                        ':cust_name'  => $app_data['customer_name'],
                        ':cust_phone' => $app_data['customer_phone'],
                        ':staff_id'   => $app_data['staff_id'],
                        ':rating'     => $rating,
                        ':comment'    => !empty($comment) ? $comment : null
                    ]);
                    $cancel_msg  = "Cảm ơn bạn đã đánh giá dịch vụ $rating sao! Ý kiến của bạn giúp chúng tôi ngày càng nâng cao chất lượng phục vụ.";
                    $cancel_type = 'success';
                }

                // Ghi nhật ký vào appointment_logs (Audit Log)
                $short_cmt = !empty($comment) ? (function_exists('mb_substr') ? mb_substr($comment, 0, 100, 'UTF-8') : substr($comment, 0, 100)) : '';
                $log_stmt = $pdo->prepare("INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) VALUES (:id, 'Đánh giá dịch vụ', 'completed', 'completed', 'Khách hàng', :note)");
                $log_stmt->execute([
                    ':id'   => $rev_app_id,
                    ':note' => "Chấm $rating sao" . (!empty($short_cmt) ? ": $short_cmt" : "")
                ]);

                $pdo->commit();
            } else {
                $cancel_msg  = "Không có quyền đánh giá hoặc lịch hẹn chưa hoàn thành.";
                $cancel_type = 'warning';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $cancel_msg  = "Lỗi khi lưu đánh giá: " . $e->getMessage();
            $cancel_type = 'danger';
        }
    }
}

// XỬ LÝ KHÁCH HÀNG YÊU CẦU HỦY LỊCH (F3.5 - Vòng đời đơn)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_appointment') {
    $posted_csrf   = (string)($_POST['csrf_token'] ?? '');
    $cancel_id     = (int)($_POST['appointment_id'] ?? 0);
    $cancel_reason = trim($_POST['cancel_reason'] ?? 'Khách bận đột xuất');

    if (!hash_equals($csrf_token, $posted_csrf)) {
        $cancel_msg  = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
        $cancel_type = 'danger';
    } else {
        try {
            $target_app = $verify_appointment_ownership($pdo, $cancel_id, $is_logged_customer, $logged_user_id, $logged_user_phone, $phone);

            if (!$target_app) {
                $cancel_msg  = 'Từ chối thao tác: Bạn chưa được xác minh quyền sở hữu đối với lịch hẹn này.';
                $cancel_type = 'danger';
            } elseif (in_array($target_app['status'], ['pending', 'confirmed'], true)) {
                $app_timestamp = strtotime($target_app['appointment_date'] . ' ' . $target_app['appointment_time']);
                $diff_hours = ($app_timestamp - time()) / 3600;

                // Quy tắc giới hạn hủy lịch trực tuyến từ cấu hình hệ thống (F3.5 & F8.2)
                $cfg_cancel_hours = (int)get_setting($pdo, 'cancel_limit_hours', '2');
                $cfg_hotline      = get_setting($pdo, 'salon_hotline', '0900 000 000');

                if ($diff_hours <= 0) {
                    $cancel_msg = "Không thể hủy trực tuyến: Lịch hẹn #$cancel_id (" . substr($target_app['appointment_time'], 0, 5) . " ngày " . date('d/m/Y', strtotime($target_app['appointment_date'])) . ") đã đến giờ hoặc đã qua thời gian hẹn. Vui lòng liên hệ trực tiếp Hotline: $cfg_hotline để được hỗ trợ!";
                    $cancel_type = 'warning';
                } elseif ($diff_hours < $cfg_cancel_hours) {
                    $remain_mins = max(1, (int)round($diff_hours * 60));
                    $cancel_msg = "Không thể hủy trực tuyến: Theo quy định của Salon, bạn chỉ được tự hủy trước giờ hẹn tối thiểu $cfg_cancel_hours tiếng (lịch hẹn #$cancel_id chỉ còn khoảng $remain_mins phút nữa là diễn ra). Vui lòng gọi Hotline: $cfg_hotline để được nhân viên hỗ trợ đổi/hủy giờ!";
                    $cancel_type = 'warning';
                } else {
                    $pdo->beginTransaction();

                    $stmt_cancel = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = :id");
                    $stmt_cancel->execute([':id' => $cancel_id]);

                    $log_stmt = $pdo->prepare("INSERT INTO appointment_logs (appointment_id, action, old_status, new_status, performed_by, note) VALUES (:id, 'Khách hàng hủy lịch', :old, 'cancelled', 'Khách hàng', :note)");
                    $log_stmt->execute([
                        ':id'   => $cancel_id,
                        ':old'  => $target_app['status'],
                        ':note' => $cancel_reason
                    ]);

                    $pdo->commit();
                    $cancel_msg = "Đã hủy lịch hẹn #$cancel_id thành công.";
                }
            } else {
                $cancel_msg  = "Lịch hẹn #$cancel_id hiện không ở trạng thái có thể hủy trực tuyến.";
                $cancel_type = 'warning';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            $cancel_msg = "Có lỗi xảy ra khi hủy lịch: " . $e->getMessage();
            $cancel_type = 'danger';
        }
    }
}

// TRA CỨU LỊCH HẸN CÓ XÁC MINH QUYỀN SỞ HỮU
$base_select_sql = "
    SELECT a.*, s.name AS service_name, s.price AS service_price, st.full_name AS staff_name,
           r.id AS review_id, r.rating AS review_rating, r.comment AS review_comment, r.status AS review_status, r.created_at AS review_date,
           (SELECT GROUP_CONCAT(srv.name SEPARATOR ', ') 
            FROM appointment_services aps 
            JOIN services srv ON aps.service_id = srv.id 
            WHERE aps.appointment_id = a.id) AS all_services_names,
           COALESCE((
               SELECT GROUP_CONCAT(aps.service_id SEPARATOR ',') 
               FROM appointment_services aps 
               WHERE aps.appointment_id = a.id
           ), CAST(a.service_id AS CHAR)) AS all_service_ids,
           (SELECT GROUP_CONCAT(CONCAT(srv.name, '::', COALESCE(aps.price, srv.price, 0), '::', COALESCE(aps.duration, srv.duration, 0)) SEPARATOR ';;;') 
            FROM appointment_services aps 
            JOIN services srv ON aps.service_id = srv.id 
            WHERE aps.appointment_id = a.id) AS services_detail_raw
    FROM appointments a
    LEFT JOIN services s ON a.service_id = s.id
    LEFT JOIN staff st ON a.staff_id = st.id
    LEFT JOIN reviews r ON a.id = r.appointment_id
";

if ($is_logged_customer) {
    $searched = true;
    try {
        $where_parts = ["(a.user_id = :uid OR (a.user_id IS NULL AND :p1 <> '' AND a.customer_phone = :p2))"];
        $q_params = [
            ':uid' => $logged_user_id,
            ':p1'  => $logged_user_phone,
            ':p2'  => $logged_user_phone
        ];
        if ($order_id > 0) {
            $where_parts[] = "a.id = :oid";
            $q_params[':oid'] = $order_id;
        }
        $stmt = $pdo->prepare($base_select_sql . " WHERE " . implode(' AND ', $where_parts) . " ORDER BY a.appointment_date DESC, a.appointment_time DESC");
        $stmt->execute($q_params);
        $appointments = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $appointments = [];
    }
} elseif ($searched) {
    // Kiểm tra giới hạn thử sai cho khách vãng lai (chống dò quét hàng loạt mã đơn)
    $now = time();
    $fail_window_start = (int)($_SESSION['guest_lookup_window'] ?? 0);
    $fail_count        = (int)($_SESSION['guest_lookup_fails'] ?? 0);
    if ($now - $fail_window_start > 300) {
        $fail_window_start = $now;
        $fail_count = 0;
        $_SESSION['guest_lookup_window'] = $fail_window_start;
        $_SESSION['guest_lookup_fails']  = 0;
    }

    if ($fail_count >= 10) {
        $wait_sec = max(1, 300 - ($now - $fail_window_start));
        $lookup_error = "Bạn đã nhập sai thông tin tra cứu quá nhiều lần. Vui lòng thử lại sau khoảng $wait_sec giây hoặc đăng nhập tài khoản thành viên.";
        $searched = false;
    } elseif ($phone === '' || $order_id <= 0) {
        $lookup_error = 'Vui lòng nhập đầy đủ cả Số điện thoại và Mã đơn hàng (VD: #24) để xác minh quyền tra cứu.';
        $searched = false;
    } elseif (!preg_match('/^0[35789][0-9]{8}$/', $phone)) {
        $lookup_error = 'Số điện thoại không đúng định dạng (gồm 10 chữ số bắt đầu bằng 03, 05, 07, 08 hoặc 09).';
        $searched = false;
    } else {
        try {
            $stmt = $pdo->prepare($base_select_sql . " WHERE a.id = :oid AND a.customer_phone = :phone LIMIT 1");
            $stmt->execute([':oid' => $order_id, ':phone' => $phone]);
            $appointments = $stmt->fetchAll();

            if (!empty($appointments)) {
                // Xác minh thành công -> lưu cặp (Mã đơn -> SĐT) vào phiên để cho phép hủy/đánh giá đúng đơn này
                $_SESSION['guest_verified_appointments'][$order_id] = $phone;
                $_SESSION['guest_lookup_fails'] = 0;
            } else {
                $_SESSION['guest_lookup_fails'] = $fail_count + 1;
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $appointments = [];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tra cứu Lịch hẹn - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">
</head>

<body>

    <!-- NAVBAR -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'appointments';
    require __DIR__ . '/../includes/navbar.php';
    ?>

    <!-- HEADER -->
    <section class="page-header py-4 bg-light text-center border-bottom">
        <div class="container">
            <p class="text-primary fw-bold mb-1"><i class="bi bi-clock-history me-1"></i> TIẾN ĐỘ & TRẠNG THÁI</p>
            <h1 class="fw-bold">Tra Cứu Lịch Hẹn Đã Đặt</h1>
            <p class="text-muted col-lg-7 mx-auto mb-0">
                <?php if ($is_logged_customer): ?>
                    Danh sách lịch hẹn được bảo mật tự động theo tài khoản thành viên <strong><?= htmlspecialchars($_SESSION['full_name'] ?? 'của bạn') ?></strong>.
                <?php else: ?>
                    Nhập <strong>Số điện thoại</strong> kèm <strong>Mã đơn hàng</strong> để xác minh quyền tra cứu, theo dõi tiến độ hoặc yêu cầu hủy lịch.
                <?php endif; ?>
            </p>
        </div>
    </section>

    <!-- TRA CỨU SECTION -->
    <section class="section-padding py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">

                    <!-- THÔNG BÁO HỦY LỊCH / ĐÁNH GIÁ NẾU CÓ -->
                    <?php if (!empty($cancel_msg)): ?>
                        <div class="alert alert-<?= $cancel_type ?> alert-dismissible fade show p-3 shadow-sm mb-4" role="alert">
                            <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($cancel_msg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- THÔNG BÁO LỖI XÁC MINH TRA CỨU NẾU CÓ -->
                    <?php if (!empty($lookup_error)): ?>
                        <div class="alert alert-warning alert-dismissible fade show p-3 shadow-sm mb-4" role="alert">
                            <i class="bi bi-shield-exclamation me-2"></i><?= htmlspecialchars($lookup_error) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- FORM TÌM KIẾM CÓ XÁC MINH QUYỀN RIÊNG TƯ -->
                    <div class="card shadow-sm border-0 mb-4 p-4 rounded-3">
                        <?php if ($is_logged_customer): ?>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div class="small text-success fw-semibold">
                                    <i class="bi bi-shield-check me-1"></i> Đã xác thực thành viên: <strong><?= htmlspecialchars($_SESSION['full_name'] ?? '') ?></strong>
                                    <?php if (!empty($logged_user_phone)): ?>
                                        <span class="text-muted">(SĐT: <?= htmlspecialchars($logged_user_phone) ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <a href="profile.php?tab=history" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-person-lines-fill me-1"></i> Xem tại Hồ sơ cá nhân
                                </a>
                            </div>
                            <form method="GET" action="my_appointments.php" class="row g-2 align-items-center">
                                <div class="col-md-8">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-hash text-primary"></i></span>
                                        <input
                                            type="text"
                                            class="form-control"
                                            name="order_code"
                                            placeholder="Lọc nhanh theo Mã đơn của bạn (VD: 24 — để trống để xem tất cả)"
                                            value="<?= htmlspecialchars($order_code_raw) ?>"
                                        >
                                    </div>
                                </div>
                                <div class="col-md-4 d-flex gap-2">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bi bi-funnel me-1"></i> Lọc đơn
                                    </button>
                                    <?php if ($order_id > 0): ?>
                                        <a href="my_appointments.php" class="btn btn-outline-secondary" title="Xem tất cả đơn của tôi">Tất cả</a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-light border small text-muted mb-3 py-2 px-3">
                                <i class="bi bi-shield-lock text-primary me-1"></i>
                                <strong>Bảo vệ quyền riêng tư:</strong> Khách chưa đăng nhập cần nhập đúng cặp <strong>Số điện thoại + Mã đơn hàng</strong> (cấp khi đặt lịch) để xem hoặc hủy đúng đơn đó. Thành viên có thể <a href="login.php" class="fw-semibold text-decoration-none">Đăng nhập</a> để xem toàn bộ lịch sử.
                            </div>
                            <form method="POST" action="my_appointments.php" class="row g-2 align-items-center">
                                <input type="hidden" name="action" value="guest_lookup">
                                <div class="col-md-5">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-telephone text-primary"></i></span>
                                        <input
                                            type="tel"
                                            class="form-control"
                                            name="phone"
                                            placeholder="Số điện thoại (VD: 0912345678)"
                                            pattern="0[35789][0-9]{8}"
                                            maxlength="10"
                                            value="<?= htmlspecialchars($phone) ?>"
                                            required
                                        >
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="input-group">
                                        <span class="input-group-text bg-white"><i class="bi bi-hash text-primary"></i></span>
                                        <input
                                            type="text"
                                            class="form-control"
                                            name="order_code"
                                            placeholder="Mã đơn (VD: 24)"
                                            value="<?= htmlspecialchars($order_code_raw) ?>"
                                            required
                                        >
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bi bi-search me-1"></i> Tra cứu
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>

                    <!-- KẾT QUẢ TRA CỨU -->
                    <?php if ($searched): ?>
                        <?php if (empty($appointments)): ?>
                            <div class="alert alert-warning text-center py-4 rounded-3 shadow-sm">
                                <i class="bi bi-exclamation-circle fs-1 d-block mb-2 text-warning"></i>
                                <h5 class="fw-bold">Không tìm thấy lịch hẹn phù hợp!</h5>
                                <?php if ($is_logged_customer): ?>
                                    <p class="text-muted">
                                        <?= $order_id > 0
                                            ? 'Tài khoản của bạn không có lịch hẹn mang mã <strong>#' . (int)$order_id . '</strong>.'
                                            : 'Tài khoản của bạn hiện chưa có lịch hẹn nào.' ?>
                                    </p>
                                <?php else: ?>
                                    <p class="text-muted">Không tìm thấy lịch hẹn khớp đồng thời với SĐT <strong><?= htmlspecialchars($phone) ?></strong> và Mã đơn <strong>#<?= (int)$order_id ?></strong>. Vui lòng kiểm tra lại thông tin đặt lịch.</p>
                                <?php endif; ?>
                                <div class="mt-3">
                                    <a href="booking.php" class="btn btn-primary px-4"><i class="bi bi-calendar-plus me-1"></i> Đặt lịch hẹn ngay</a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold mb-0 text-dark">
                                    Tìm thấy <span class="text-primary"><?= count($appointments) ?></span> lịch hẹn của bạn:
                                </h5>
                                <span class="badge bg-light text-dark border px-3 py-2">
                                    <?= $is_logged_customer
                                        ? 'Tài khoản: ' . htmlspecialchars($_SESSION['username'] ?? $_SESSION['full_name'] ?? '')
                                        : 'Đơn đã xác minh: #' . (int)$order_id ?>
                                </span>
                            </div>

                            <!-- NHẮC LỊCH HẸN TỰ ĐỘNG QUA WEB (M6 - F6.4) -->
                            <?php
                            $now_ts = time();
                            $today_ymd = date('Y-m-d', $now_ts);
                            $upcoming_today = array_filter($appointments, function($a) use ($now_ts, $today_ymd) {
                                if ($a['appointment_date'] !== $today_ymd) {
                                    return false;
                                }
                                if ($a['status'] === 'in_progress') {
                                    return true;
                                }
                                if ($a['status'] === 'confirmed') {
                                    $app_ts = strtotime($a['appointment_date'] . ' ' . $a['appointment_time']);
                                    return $app_ts !== false && $app_ts >= $now_ts;
                                }
                                return false;
                            });
                            if (!empty($upcoming_today)):
                                usort($upcoming_today, function($a, $b) {
                                    return strcmp($a['appointment_time'], $b['appointment_time']);
                                });
                                $next_app = reset($upcoming_today);
                                $is_serving_now = ($next_app['status'] === 'in_progress');
                            ?>
                                <div class="alert alert-info border-info-subtle shadow-sm p-3 mb-3 d-flex align-items-center gap-3 rounded-3">
                                    <div class="fs-2 text-info"><i class="bi bi-bell-fill"></i></div>
                                    <div>
                                        <h6 class="fw-bold mb-1 text-dark">
                                            <i class="bi bi-alarm me-1 text-info"></i>
                                            <?= $is_serving_now ? 'Lịch hẹn hôm nay đang được thực hiện!' : 'Nhắc lịch hẹn hôm nay!' ?>
                                        </h6>
                                        <div class="small text-dark">
                                            Bạn có lịch hẹn <strong><?= htmlspecialchars(!empty($next_app['all_services_names']) ? $next_app['all_services_names'] : ($next_app['service_name'] ?? 'Dịch vụ')) ?></strong> vào lúc <strong><?= substr($next_app['appointment_time'], 0, 5) ?> hôm nay</strong> (Chuyên viên: <strong><?= htmlspecialchars($next_app['staff_name'] ?? $cfg_salon_name) ?></strong>).
                                            <?= $is_serving_now ? 'Chuyên viên đang phục vụ bạn tại Salon.' : 'Vui lòng đến trước 10 phút để được phục vụ tốt nhất!' ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php foreach ($appointments as $app): ?>
                                <?php
                                // Phân tách chi tiết danh sách dịch vụ trong đơn
                                $detailed_services = [];
                                if (!empty($app['services_detail_raw'])) {
                                    $items = explode(';;;', $app['services_detail_raw']);
                                    foreach ($items as $it) {
                                        $parts = explode('::', $it);
                                        if (count($parts) >= 3) {
                                            $detailed_services[] = [
                                                'name'     => $parts[0],
                                                'price'    => (float)$parts[1],
                                                'duration' => (int)$parts[2]
                                            ];
                                        }
                                    }
                                }
                                $is_combo = (count($detailed_services) > 1);
                                ?>
                                <div class="card shadow-sm border-0 mb-3 rounded-3" id="appointment-card-<?= (int)$app['id'] ?>">
                                    <div class="card-body p-4">
                                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <?php if ($is_combo): ?>
                                                    <h5 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2 flex-wrap">
                                                        <span><i class="bi bi-stars text-primary me-1"></i>Combo Làm Đẹp</span>
                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle small fw-normal">
                                                            <?= count($detailed_services) ?> dịch vụ
                                                        </span>
                                                    </h5>
                                                <?php else: ?>
                                                    <h5 class="fw-bold mb-1 text-dark">
                                                        <i class="bi bi-scissors text-primary me-1"></i><?= htmlspecialchars($app['service_name'] ?? (!empty($app['all_services_names']) ? $app['all_services_names'] : 'Dịch vụ Salon')) ?>
                                                    </h5>
                                                <?php endif; ?>
                                                <div class="text-muted small">
                                                    Mã đơn: <strong>#<?= (int)$app['id'] ?></strong> | Khách: <?= htmlspecialchars($app['customer_name']) ?>
                                                    <?php if ((int)$app['total_duration'] > 0): ?>
                                                        | <i class="bi bi-clock me-1"></i><?= (int)$app['total_duration'] ?> phút
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div>
                                                <?php
                                                $app_ts = strtotime($app['appointment_date'] . ' ' . $app['appointment_time']);
                                                $is_app_past = ($app_ts < time());

                                                if ($app['status'] === 'pending' && $is_app_past) {
                                                    echo '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2"><i class="bi bi-clock-history me-1"></i>Đã quá hạn (Hết hạn duyệt)</span>';
                                                } else {
                                                    switch ($app['status']) {
                                                        case 'pending':
                                                            echo '<span class="badge bg-warning text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1"></i>Đang chờ duyệt</span>';
                                                            break;
                                                        case 'confirmed':
                                                            echo '<span class="badge bg-primary px-3 py-2"><i class="bi bi-check-circle me-1"></i>Đã xác nhận</span>';
                                                            break;
                                                        case 'in_progress':
                                                            echo '<span class="badge bg-info text-dark px-3 py-2"><i class="bi bi-play-circle me-1"></i>Đang thực hiện</span>';
                                                            break;
                                                        case 'completed':
                                                            echo '<span class="badge bg-success px-3 py-2"><i class="bi bi-check2-all me-1"></i>Đã hoàn thành</span>';
                                                            break;
                                                        case 'cancelled':
                                                            echo '<span class="badge bg-secondary px-3 py-2"><i class="bi bi-x-circle me-1"></i>Đã hủy</span>';
                                                            break;
                                                    }
                                                }
                                                ?>
                                            </div>
                                        </div>

                                        <hr class="my-3">

                                        <?php if (!empty($detailed_services)): ?>
                                            <div class="p-3 bg-light rounded-3 my-3 border border-light-subtle">
                                                <small class="text-muted fw-bold d-block mb-2 text-uppercase" style="letter-spacing: 0.5px;">
                                                    <i class="bi bi-list-check text-primary me-1"></i> Chi tiết các dịch vụ trong đơn (<?= count($detailed_services) ?>):
                                                </small>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <?php foreach ($detailed_services as $ds): ?>
                                                        <span class="badge bg-white text-dark border py-2 px-3 fw-normal shadow-sm">
                                                            <i class="bi bi-check-circle-fill text-success me-1"></i><strong><?= htmlspecialchars($ds['name']) ?></strong> 
                                                            <span class="text-muted small ms-1">(<?= $ds['duration'] ?> phút)</span> 
                                                            <span class="text-primary fw-bold ms-1"><?= number_format($ds['price'], 0, ',', '.') ?> đ</span>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <div class="row g-2 text-muted small mb-3">
                                            <div class="col-sm-6">
                                                <i class="bi bi-person-badge me-1 text-primary"></i> Chuyên viên: 
                                                <strong class="text-dark"><?= htmlspecialchars($app['staff_name'] ?? 'Tự động sắp xếp') ?></strong>
                                            </div>
                                            <div class="col-sm-6">
                                                <i class="bi bi-cash-coin me-1 text-success"></i> Chi phí: 
                                                <strong class="text-primary fw-bold">
                                                    <?= number_format((float)($app['total_price'] > 0 ? $app['total_price'] : ($app['service_price'] ?? 0)), 0, ',', '.') ?> VNĐ
                                                </strong>
                                            </div>
                                            <div class="col-sm-6">
                                                <i class="bi bi-calendar-event me-1 text-primary"></i> Ngày hẹn: 
                                                <strong class="text-dark"><?= date('d/m/Y', strtotime($app['appointment_date'])) ?></strong>
                                            </div>
                                            <div class="col-sm-6">
                                                <i class="bi bi-clock-history me-1 text-primary"></i> Khung giờ: 
                                                <strong class="text-dark"><?= substr($app['appointment_time'], 0, 5) ?></strong>
                                            </div>
                                        </div>

                                        <?php if (!empty($app['note'])): ?>
                                            <div class="p-2 bg-light rounded small text-muted mb-3">
                                                <i class="bi bi-chat-quote me-1"></i> <strong>Ghi chú:</strong> <?= htmlspecialchars($app['note']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- HIỂN THỊ ĐÁNH GIÁ NẾU CÓ (M6 - F6.1) -->
                                        <?php if (!empty($app['review_id'])): ?>
                                            <div class="p-3 bg-warning-subtle rounded border border-warning-subtle text-dark small mb-3">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="fw-bold text-dark">
                                                        <i class="bi bi-star-fill text-warning me-1"></i>Đánh giá của bạn: 
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <i class="bi bi-star<?= $i <= (int)$app['review_rating'] ? '-fill text-warning' : ' text-muted' ?>"></i>
                                                        <?php endfor; ?>
                                                        (<?= (int)$app['review_rating'] ?>/5 sao)
                                                    </span>
                                                    <span class="text-muted small">
                                                        <?= date('d/m/Y', strtotime($app['review_date'])) ?>
                                                        <?php if (($app['review_status'] ?? '') === 'hidden'): ?>
                                                            <span class="badge bg-secondary ms-1">Đang ẩn công khai</span>
                                                        <?php elseif (($app['review_status'] ?? '') === 'pending'): ?>
                                                            <span class="badge bg-warning text-dark ms-1">Chờ duyệt</span>
                                                        <?php endif; ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($app['review_comment'])): ?>
                                                    <div class="fst-italic text-secondary mt-1">"<?= htmlspecialchars($app['review_comment']) ?>"</div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- THAO TÁC: ĐẶT LẠI (F2.7), ĐÁNH GIÁ (F6.1) VÀ HỦY ĐƠN (F3.5) -->
                                        <div class="d-flex flex-wrap justify-content-end gap-2 pt-2 border-top">

                                            <!-- Nút Đánh giá & Chấm sao dịch vụ (F6.1 - khi đã hoàn thành) -->
                                            <?php if ($app['status'] === 'completed'): ?>
                                                <button 
                                                    type="button" 
                                                    class="btn btn-sm <?= !empty($app['review_id']) ? 'btn-outline-warning' : 'btn-warning text-dark fw-bold shadow-sm' ?> review-btn"
                                                    data-id="<?= $app['id'] ?>"
                                                    data-service="<?= htmlspecialchars(!empty($app['all_services_names']) ? $app['all_services_names'] : ($app['service_name'] ?? 'Dịch vụ')) ?>"
                                                    data-staff="<?= htmlspecialchars($app['staff_name'] ?? 'Chuyên viên tiệm') ?>"
                                                    data-rating="<?= (int)($app['review_rating'] ?? 5) ?>"
                                                    data-comment="<?= htmlspecialchars($app['review_comment'] ?? '') ?>"
                                                >
                                                    <i class="bi bi-star-fill me-1"></i> <?= !empty($app['review_id']) ? 'Sửa đánh giá' : 'Đánh giá dịch vụ' ?>
                                                </button>
                                            <?php endif; ?>

                                            <!-- Nút Đặt lại dịch vụ (Re-booking - F2.7) -->
                                            <?php
                                            $my_rebook_srv = !empty($app['all_service_ids']) ? $app['all_service_ids'] : $app['service_id'];
                                            $my_rebook_url = "booking.php?service_ids=" . urlencode($my_rebook_srv) . (!empty($app['staff_id']) ? "&staff_id=" . (int)$app['staff_id'] : "");
                                            ?>
                                            <a 
                                                href="<?= $my_rebook_url ?>" 
                                                class="btn btn-sm btn-outline-primary"
                                                title="Đặt lại toàn bộ dịch vụ và thợ quen này"
                                            >
                                                <i class="bi bi-arrow-repeat me-1"></i> Đặt lại dịch vụ này
                                            </a>

                                            <!-- Nút Hủy lịch hẹn (F3.5) -->
                                            <?php if (in_array($app['status'], ['pending', 'confirmed'], true)): ?>
                                                <button 
                                                    type="button" 
                                                    class="btn btn-sm btn-outline-danger cancel-app-btn"
                                                    data-id="<?= $app['id'] ?>"
                                                    data-service="<?= htmlspecialchars(!empty($app['all_services_names']) ? $app['all_services_names'] : ($app['service_name'] ?? 'Lịch hẹn')) ?>"
                                                    data-datetime="<?= date('d/m/Y', strtotime($app['appointment_date'])) ?> lúc <?= substr($app['appointment_time'], 0, 5) ?>"
                                                >
                                                    <i class="bi bi-x-circle me-1"></i> Yêu cầu hủy lịch
                                                </button>
                                            <?php endif; ?>

                                        </div>

                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </section>

    <!-- MODAL XÁC NHẬN HỦY LỊCH HẸN (F3.5) -->
    <div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-octagon me-1"></i> Hủy Lịch Hẹn</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="my_appointments.php">
                    <input type="hidden" name="action" value="cancel_appointment">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="appointment_id" id="cancelAppId">
                    <input type="hidden" name="phone" value="<?= htmlspecialchars($phone) ?>">
                    <div class="modal-body p-4">
                        <p class="mb-2">Bạn có chắc muốn hủy lịch hẹn <strong id="cancelAppTitle" class="text-danger"></strong> không?</p>
                        <p class="text-muted small mb-3">Thời gian: <span id="cancelAppTime" class="fw-semibold text-dark"></span></p>

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Lý do hủy lịch:</label>
                            <select class="form-select" name="cancel_reason">
                                <option value="Bận việc đột xuất">Bận việc đột xuất</option>
                                <option value="Muốn dời sang ngày khác">Muốn dời sang ngày khác</option>
                                <option value="Đổi ý không muốn làm dịch vụ nữa">Đổi ý không muốn làm dịch vụ nữa</option>
                                <option value="Lý do cá nhân khác">Lý do cá nhân khác</option>
                            </select>
                        </div>

                        <div class="alert alert-warning small mb-0">
                            <i class="bi bi-info-circle me-1"></i> <strong>Lưu ý:</strong> Theo quy định của Salon, lịch hẹn chỉ có thể hủy trực tuyến trước giờ bắt đầu tối thiểu <strong><?= (int)get_setting($pdo, 'cancel_limit_hours', '2') ?> tiếng</strong>.
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-danger">Xác Nhận Hủy Lịch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL ĐÁNH GIÁ & CHẤM SAO DỊCH VỤ (M6 - F6.1) -->
    <div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-star-fill me-1"></i> Đánh Giá Dịch Vụ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="my_appointments.php" id="reviewForm">
                    <input type="hidden" name="action" value="submit_review">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="appointment_id" id="reviewAppId">
                    <input type="hidden" name="phone" value="<?= htmlspecialchars($phone) ?>">
                    <input type="hidden" name="rating" id="reviewRatingInput" value="5">

                    <div class="modal-body p-4 text-center">
                        <h6 class="fw-bold mb-1" id="reviewServiceTitle"></h6>
                        <p class="text-muted small mb-3">Chuyên viên phụ trách: <strong id="reviewStaffName" class="text-primary"></strong></p>

                        <!-- BỘ CHỌN SỐ SAO TƯƠNG TÁC (1 - 5 SAO) -->
                        <div class="mb-2">
                            <label class="form-label fw-bold d-block small mb-2">Chất lượng phục vụ:</label>
                            <div class="d-inline-flex gap-2 fs-2 text-warning" id="starContainer" style="cursor: pointer;">
                                <i class="bi bi-star-fill star-item" data-value="1"></i>
                                <i class="bi bi-star-fill star-item" data-value="2"></i>
                                <i class="bi bi-star-fill star-item" data-value="3"></i>
                                <i class="bi bi-star-fill star-item" data-value="4"></i>
                                <i class="bi bi-star-fill star-item" data-value="5"></i>
                            </div>
                            <div class="fw-bold text-primary mt-1" id="starDescription">5 sao - Rất tuyệt vời!</div>
                        </div>

                        <div class="mt-4 text-start">
                            <label class="form-label fw-bold small">Cảm nhận của bạn về trải nghiệm dịch vụ:</label>
                            <textarea class="form-control" name="comment" id="reviewCommentText" rows="3" placeholder="Chia sẻ cảm nhận về thái độ phục vụ, tay nghề thợ hoặc không gian tiệm..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-warning text-dark fw-bold" id="submitReviewBtn"><i class="bi bi-send-fill me-1"></i> Gửi Đánh Giá</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- FOOTER -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>

    <!-- SCRIPT MODAL HỦY LỊCH HẸN & ĐÁNH GIÁ DỊCH VỤ -->
    <script>
        document.querySelectorAll('.cancel-app-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('cancelAppId').value = this.dataset.id;
                document.getElementById('cancelAppTitle').textContent = '#' + this.dataset.id + ' (' + this.dataset.service + ')';
                document.getElementById('cancelAppTime').textContent = this.dataset.datetime;

                const cancelModal = new bootstrap.Modal(document.getElementById('cancelModal'));
                cancelModal.show();
            });
        });

        // Xử lý bộ chọn số sao và mở Modal Đánh giá (M6 - F6.1)
        const starDescriptions = {
            1: '1 sao - Rất không hài lòng',
            2: '2 sao - Chưa hài lòng',
            3: '3 sao - Bình thường',
            4: '4 sao - Hài lòng',
            5: '5 sao - Rất tuyệt vời!'
        };

        function setStars(val) {
            document.getElementById('reviewRatingInput').value = val;
            document.getElementById('starDescription').textContent = starDescriptions[val] || (val + ' sao');
            document.querySelectorAll('#starContainer .star-item').forEach(star => {
                const starVal = parseInt(star.dataset.value);
                if (starVal <= val) {
                    star.classList.remove('bi-star');
                    star.classList.add('bi-star-fill');
                } else {
                    star.classList.remove('bi-star-fill');
                    star.classList.add('bi-star');
                }
            });
        }

        document.querySelectorAll('#starContainer .star-item').forEach(star => {
            star.addEventListener('click', function() {
                setStars(parseInt(this.dataset.value));
            });
        });

        document.querySelectorAll('.review-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('reviewAppId').value = this.dataset.id;
                document.getElementById('reviewServiceTitle').textContent = this.dataset.service;
                document.getElementById('reviewStaffName').textContent = this.dataset.staff;
                document.getElementById('reviewCommentText').value = this.dataset.comment || '';

                const initialRating = parseInt(this.dataset.rating) || 5;
                setStars(initialRating);

                const reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));
                reviewModal.show();
            });
        });

        // Chống bấm đúp khi gửi đánh giá
        const reviewForm = document.getElementById('reviewForm');
        const submitReviewBtn = document.getElementById('submitReviewBtn');
        if (reviewForm && submitReviewBtn) {
            reviewForm.addEventListener('submit', function() {
                submitReviewBtn.disabled = true;
                submitReviewBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Đang gửi...';
            });
        }

        // Tự động cuộn tới hóa đơn & bật Modal Đánh giá khi đi từ Hồ sơ cá nhân (?open_review=<id>)
        const openReviewId = new URLSearchParams(window.location.search).get('open_review');
        if (openReviewId) {
            const targetCard = document.getElementById('appointment-card-' + openReviewId);
            const targetReviewBtn = document.querySelector('.review-btn[data-id="' + CSS.escape(openReviewId) + '"]');
            if (targetCard) {
                targetCard.classList.add('border', 'border-warning', 'border-2');
                targetCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            if (targetReviewBtn) {
                setTimeout(() => targetReviewBtn.click(), 200);
            }
        }
    </script>

</body>

</html>
