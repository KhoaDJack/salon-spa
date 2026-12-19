<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Lấy thông tin thợ
try {
    $st_stmt = $pdo->prepare("SELECT * FROM staff WHERE id = :id LIMIT 1");
    $st_stmt->execute([':id' => $my_staff_id]);
    $my_profile = $st_stmt->fetch();
} catch (PDOException $e) {
    $my_profile = [];
}

$my_name = $my_profile['full_name'] ?? ($_SESSION['full_name'] ?? 'Chuyên viên');
$my_position = $my_profile['position'] ?? ($is_unlinked_staff ? 'Chưa liên kết hồ sơ thợ' : 'Chuyên viên làm đẹp');

// Lấy danh sách đánh giá của khách dành riêng cho thợ này (F6.2, F7.4)
$filter_star = $_GET['rating'] ?? 'all';

$where = ["r.staff_id = :sid", "r.status = 'approved'"];
$params = [':sid' => $my_staff_id];

if ($filter_star !== 'all' && in_array((int)$filter_star, [1, 2, 3, 4, 5], true)) {
    $where[] = "r.rating = :rating";
    $params[':rating'] = (int)$filter_star;
}

$where_sql = implode(' AND ', $where);

try {
    // Thống kê sao trung bình
    $stat_stmt = $pdo->prepare("
        SELECT 
            COUNT(id) as total_reviews,
            AVG(rating) as avg_rating,
            SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as star_5,
            SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as star_4,
            SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as star_3,
            SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as star_2,
            SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as star_1,
            SUM(CASE WHEN rating <= 2 THEN 1 ELSE 0 END) as star_low
        FROM reviews
        WHERE staff_id = :sid AND status = 'approved'
    ");
    $stat_stmt->execute([':sid' => $my_staff_id]);
    $review_stats = $stat_stmt->fetch();

    $total_reviews = (int)($review_stats['total_reviews'] ?? 0);
    $avg_rating = ($total_reviews > 0 && $review_stats['avg_rating']) ? round((float)$review_stats['avg_rating'], 1) : 0.0;

    // Lấy danh sách phản hồi (hỗ trợ cả đơn Combo nhiều dịch vụ)
    $sql = "
        SELECT r.*, a.appointment_date,
               COALESCE((
                   SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                   FROM appointment_services aps
                   JOIN services srv ON aps.service_id = srv.id
                   WHERE aps.appointment_id = a.id
               ), s.name, 'Dịch vụ Salon') AS service_name
        FROM reviews r
        LEFT JOIN appointments a ON r.appointment_id = a.id
        LEFT JOIN services s ON a.service_id = s.id
        WHERE $where_sql
        ORDER BY r.created_at DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reviews = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $reviews = [];
    $avg_rating = 0.0;
    $total_reviews = 0;
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đánh Giá Của Khách Hàng - Cổng Nhân Viên - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .review-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
            transition: transform 0.2s ease;
        }
        .review-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.08);
        }
    </style>
</head>

<body class="admin-layout">
    <?php require_once __DIR__ . '/_sidebar.php'; ?>

    <!-- NAVBAR DÀNH RIÊNG CHO NHÂN VIÊN -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="index.php">
                💈 <?= htmlspecialchars($cfg_salon_name) ?> <span class="badge bg-warning text-dark ms-1">Chuyên Viên</span>
            </a>

            <div class="navbar-nav me-auto ms-3 d-flex flex-row gap-3">
                <a class="nav-link text-white-50" href="index.php">
                    <i class="bi bi-calendar-check me-1"></i> Lịch Hẹn Của Tôi
                </a>
                <a class="nav-link text-white-50" href="shifts.php">
                    <i class="bi bi-clock-history me-1"></i> Ca Trực Của Tôi
                </a>
                <a class="nav-link text-white fw-semibold active" href="reviews.php">
                    <i class="bi bi-star-fill me-1 text-warning"></i> Đánh Giá Của Khách
                </a>
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Năng Suất Cá Nhân
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Bảng Dịch Vụ & Giá
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <span class="text-light small d-none d-md-inline">
                    Xin chào, <strong><?= htmlspecialchars($my_name) ?></strong> 
                    <span class="badge bg-warning text-dark"><?= htmlspecialchars($my_position) ?></span>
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

        <?php if (!empty($is_unlinked_staff)): ?>
            <div class="alert alert-warning border-start border-4 border-warning shadow-sm mb-4" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill fs-4 text-warning me-3"></i>
                    <div>
                        <h6 class="fw-bold mb-1">Tài khoản chưa được liên kết với Hồ sơ Chuyên viên / Thợ!</h6>
                        <p class="mb-0 small">
                            Tài khoản <strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong> hiện chưa được gán với hồ sơ thợ nào trong hệ thống. 
                            Vui lòng liên hệ Quản trị viên (Admin) vào mục <strong>Quản lý Tài khoản (<code>/admin/users.php</code>)</strong> để chọn <em>"Liên Kết Hồ Sơ Thợ"</em> cho tài khoản của bạn.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- HEADER TRANG -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-star-fill text-warning me-2"></i>Đánh Giá & Phản Hồi Từ Khách Hàng (F6.2)
                </h3>
                <p class="text-muted mb-0 small">
                    Xem cảm nhận và số sao khách hàng dành cho dịch vụ do bạn thực hiện
                </p>
            </div>
            <div class="mt-3 mt-md-0">
                <form method="GET" class="d-flex gap-2">
                    <select name="rating" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="all" <?= ($filter_star === 'all') ? 'selected' : '' ?>>-- Tất cả số sao --</option>
                        <option value="5" <?= ($filter_star === '5') ? 'selected' : '' ?>>⭐⭐⭐⭐⭐ (5 sao)</option>
                        <option value="4" <?= ($filter_star === '4') ? 'selected' : '' ?>>⭐⭐⭐⭐ (4 sao)</option>
                        <option value="3" <?= ($filter_star === '3') ? 'selected' : '' ?>>⭐⭐⭐ (3 sao)</option>
                        <option value="2" <?= ($filter_star === '2') ? 'selected' : '' ?>>⭐⭐ (2 sao)</option>
                        <option value="1" <?= ($filter_star === '1') ? 'selected' : '' ?>>⭐ (1 sao)</option>
                    </select>
                </form>
            </div>
        </div>

        <!-- THỐNG KÊ SAO TRUNG BÌNH -->
        <div class="row g-3 mb-4">
            <div class="col-md-4 col-sm-12">
                <div class="card stat-card bg-white p-4 text-center">
                    <div class="text-muted small fw-semibold">ĐIỂM ĐÁNH GIÁ TRUNG BÌNH</div>
                    <div class="display-4 fw-bold <?= $total_reviews > 0 ? 'text-warning' : 'text-secondary' ?> my-2">
                        ⭐ <?= number_format((float)$avg_rating, 1) ?>
                    </div>
                    <div class="text-muted small">
                        <?php if ($total_reviews > 0): ?>
                            Dựa trên <strong><?= $total_reviews ?></strong> lượt phản hồi từ khách hàng
                        <?php else: ?>
                            Chưa có ai đánh giá (<strong>0</strong> lượt phản hồi)
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-8 col-sm-12">
                <div class="card stat-card bg-white p-4">
                    <div class="text-muted small fw-semibold mb-3">PHÂN BỐ ĐÁNH GIÁ</div>
                    <?php
                    $star_bars = [
                        5 => ['label' => '5 sao ⭐', 'count' => (int)($review_stats['star_5'] ?? 0), 'color' => 'bg-success'],
                        4 => ['label' => '4 sao ⭐', 'count' => (int)($review_stats['star_4'] ?? 0), 'color' => 'bg-primary'],
                        3 => ['label' => '3 sao ⭐', 'count' => (int)($review_stats['star_3'] ?? 0), 'color' => 'bg-info'],
                        2 => ['label' => '2 sao ⭐', 'count' => (int)($review_stats['star_2'] ?? 0), 'color' => 'bg-warning'],
                        1 => ['label' => '1 sao ⭐', 'count' => (int)($review_stats['star_1'] ?? 0), 'color' => 'bg-danger'],
                    ];
                    foreach ($star_bars as $bar):
                        $pct = $total_reviews > 0 ? ($bar['count'] / $total_reviews * 100) : 0;
                    ?>
                        <div class="d-flex align-items-center mb-2">
                            <span style="width: 70px;" class="small fw-semibold"><?= $bar['label'] ?></span>
                            <div class="progress flex-grow-1 mx-2" style="height: 10px;">
                                <div class="progress-bar <?= $bar['color'] ?>" style="width: <?= $pct ?>%"></div>
                            </div>
                            <span class="small text-muted" style="width: 40px;"><?= $bar['count'] ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- DANH SÁCH NHẬN XÉT CỦA KHÁCH -->
        <div class="row g-3">
            <?php if (empty($reviews)): ?>
                <div class="col-12">
                    <div class="card stat-card bg-white p-5 text-center text-muted">
                        <i class="bi bi-chat-square-heart fs-1 text-secondary mb-2"></i>
                        <h5>Chưa có đánh giá nào phù hợp</h5>
                        <p class="mb-0">Hãy tiếp tục phục vụ khách hàng thật chu đáo để nhận được những đánh giá 5 sao nhé!</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($reviews as $rev): ?>
                    <div class="col-md-6 col-sm-12">
                        <div class="card review-card bg-white p-3 h-100">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($rev['customer_name']) ?></div>
                                    <small class="text-muted"><i class="bi bi-scissors me-1"></i><?= htmlspecialchars($rev['service_name'] ?? 'Dịch vụ Salon') ?></small>
                                </div>
                                <div class="text-warning fs-5">
                                    <?= str_repeat('⭐', (int)$rev['rating']) ?>
                                </div>
                            </div>
                            <?php if (!empty(trim($rev['comment'] ?? ''))): ?>
                                <p class="text-secondary small mb-2 fst-italic">
                                    "<?= htmlspecialchars($rev['comment']) ?>"
                                </p>
                            <?php else: ?>
                                <p class="text-muted small mb-2 fst-italic">
                                    Khách chỉ chấm sao, không để lại lời bình
                                </p>
                            <?php endif; ?>
                            <div class="mt-auto pt-2 border-top text-muted small d-flex justify-content-between">
                                <span>Mã đơn: #<?= $rev['appointment_id'] ?></span>
                                <span><?= date('d/m/Y H:i', strtotime($rev['created_at'])) ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
