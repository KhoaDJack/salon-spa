<?php
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name = get_salon_name($pdo);

$token = trim($_GET['token'] ?? '');
$http_status = 200;
$payment = null;
$message = '';

if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $http_status = 404;
    $message = 'Mã thanh toán demo không hợp lệ hoặc đã hết hạn.';
} else {
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT p.appointment_id, p.status AS payment_status, a.status AS appointment_status,
                    COALESCE(a.total_price, 0) AS total_price
             FROM demo_payments p
             JOIN appointments a ON a.id = p.appointment_id
             WHERE p.token_hash = :token_hash
             FOR UPDATE"
        );
        $stmt->execute([':token_hash' => hash('sha256', $token)]);
        $payment = $stmt->fetch();

        if (!$payment) {
            $pdo->rollBack();
            $http_status = 404;
            $message = 'Mã thanh toán demo không hợp lệ hoặc đã hết hạn.';
        } elseif ($payment['appointment_status'] === 'cancelled') {
            $pdo->rollBack();
            $http_status = 409;
            $message = 'Lịch hẹn đã bị hủy nên không thể xác nhận thanh toán.';
            $payment = null;
        } else {
            if ($payment['payment_status'] !== 'paid') {
                $update = $pdo->prepare(
                    "UPDATE demo_payments SET status = 'paid', paid_at = CURRENT_TIMESTAMP
                     WHERE appointment_id = :appointment_id AND status = 'pending'"
                );
                $update->execute([':appointment_id' => $payment['appointment_id']]);
                $payment['payment_status'] = 'paid';
            }
            $pdo->commit();
            $message = 'Giao dịch demo đã được ghi nhận thành công.';
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage());
        $http_status = 500;
        $message = 'Không thể xác nhận giao dịch demo. Vui lòng thử lại sau.';
        $payment = null;
    }
}

http_response_code($http_status);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Xác nhận thanh toán demo - <?= htmlspecialchars($cfg_salon_name) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <main class="container py-5">
        <div class="card shadow-sm mx-auto" style="max-width: 560px;">
            <div class="card-body text-center p-4 p-md-5">
                <span class="badge text-bg-warning mb-3">THANH TOÁN GIẢ LẬP</span>
                <?php if ($payment && $payment['payment_status'] === 'paid'): ?>
                    <div class="text-success display-3 mb-2" aria-hidden="true">✓</div>
                    <h1 class="h3 fw-bold">Thanh toán demo thành công</h1>
                    <p class="text-muted"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="mb-1">Mã lịch: <strong>#<?= (int)$payment['appointment_id'] ?></strong></p>
                    <p class="fs-4 fw-bold text-primary"><?= number_format((float)$payment['total_price'], 0, ',', '.') ?> VNĐ</p>
                <?php else: ?>
                    <div class="text-danger display-3 mb-2" aria-hidden="true">!</div>
                    <h1 class="h3 fw-bold">Không thể xác nhận thanh toán</h1>
                    <p class="text-muted"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <p class="small text-muted border-top pt-3 mt-4 mb-0">
                    Đây chỉ là luồng demo để trình bày. Không có ngân hàng hoặc dịch vụ thanh toán nào được gọi và không có tiền thật được chuyển.
                </p>
                <a href="../index.php" class="btn btn-primary mt-4">Về trang chủ</a>
            </div>
        </div>
    </main>
</body>
</html>
