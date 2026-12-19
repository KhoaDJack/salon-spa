<?php
/**
 * Handler dùng chung cho API thông báo thời gian thực (M6 - F6.5).
 * Yêu cầu file gọi phải đã qua auth_check.php của portal tương ứng và nạp config/db.php.
 */

header('Content-Type: application/json; charset=utf-8');

$last_id  = (int)($_GET['last_id'] ?? 0);
$role     = $_SESSION['role'] ?? '';
$staff_id = !empty($_SESSION['staff_id']) ? (int)$_SESSION['staff_id'] : 0;

if (!in_array($role, ['admin', 'manager', 'receptionist', 'staff'], true)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Không có quyền truy cập']);
    exit;
}

$service_names_subquery = "
    COALESCE((SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
              FROM appointment_services aps
              JOIN services srv ON aps.service_id = srv.id
              WHERE aps.appointment_id = a.id), s.name, 'Dịch vụ') AS service_names
";

try {
    // Trường hợp tài khoản nhân viên chưa được liên kết hồ sơ thợ
    if ($role === 'staff' && $staff_id <= 0) {
        echo json_encode([
            'status'       => ($last_id <= 0) ? 'init' : 'ok',
            'has_new'      => false,
            'latest_id'    => max(0, $last_id),
            'unread_count' => 0,
            'new_items'    => []
        ]);
        exit;
    }

    // 1. Lần gọi đầu tiên (last_id == 0): trả về ID mới nhất toàn bảng làm mốc tránh lặp init khi thợ chưa có đơn
    if ($last_id <= 0) {
        $max_id = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM appointments")->fetchColumn();

        if ($role === 'staff') {
            $count_stmt = $pdo->prepare("
                SELECT COUNT(*) FROM appointments
                WHERE staff_id = :sid AND appointment_date = CURDATE() AND status IN ('pending', 'confirmed')
            ");
            $count_stmt->execute([':sid' => $staff_id]);
            $unread = (int)$count_stmt->fetchColumn();
        } else {
            $unread = (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'pending'")->fetchColumn();
        }

        echo json_encode([
            'status'       => 'init',
            'latest_id'    => $max_id,
            'unread_count' => $unread,
            'new_items'    => []
        ]);
        exit;
    }

    // 2. Polling định kỳ: kiểm tra các lịch hẹn mới có id > last_id
    if ($role === 'staff') {
        $stmt = $pdo->prepare("
            SELECT a.id, a.customer_name, a.customer_phone, a.appointment_date, a.appointment_time, a.status,
                   st.full_name AS staff_name,
                   $service_names_subquery
            FROM appointments a
            LEFT JOIN services s ON a.service_id = s.id
            LEFT JOIN staff st ON a.staff_id = st.id
            WHERE a.id > :last_id AND a.staff_id = :sid AND a.status != 'cancelled'
            ORDER BY a.id ASC
            LIMIT 5
        ");
        $stmt->execute([':last_id' => $last_id, ':sid' => $staff_id]);
        $new_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count_stmt = $pdo->prepare("
            SELECT COUNT(*) FROM appointments
            WHERE staff_id = :sid AND appointment_date = CURDATE() AND status IN ('pending', 'confirmed')
        ");
        $count_stmt->execute([':sid' => $staff_id]);
        $unread = (int)$count_stmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("
            SELECT a.id, a.customer_name, a.customer_phone, a.appointment_date, a.appointment_time, a.status,
                   st.full_name AS staff_name,
                   $service_names_subquery
            FROM appointments a
            LEFT JOIN services s ON a.service_id = s.id
            LEFT JOIN staff st ON a.staff_id = st.id
            WHERE a.id > :last_id
            ORDER BY a.id ASC
            LIMIT 5
        ");
        $stmt->execute([':last_id' => $last_id]);
        $new_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $unread = (int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE status = 'pending'")->fetchColumn();
    }

    $latest_id = $last_id;
    foreach ($new_items as $item) {
        if ((int)$item['id'] > $latest_id) {
            $latest_id = (int)$item['id'];
        }
    }

    echo json_encode([
        'status'       => 'ok',
        'has_new'      => !empty($new_items),
        'latest_id'    => $latest_id,
        'unread_count' => $unread,
        'new_items'    => $new_items
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống thông báo.']);
}
