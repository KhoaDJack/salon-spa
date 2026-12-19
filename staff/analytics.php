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

// Lọc khoảng thời gian
$range = $_GET['range'] ?? 'this_month';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

$today = date('Y-m-d');
if ($range === 'today') {
    $date_from = $today;
    $date_to = $today;
} elseif ($range === 'this_week') {
    $date_from = date('Y-m-d', strtotime('monday this week'));
    $date_to = date('Y-m-d', strtotime('sunday this week'));
} elseif ($range === 'this_month') {
    $date_from = date('Y-m-01');
    $date_to = date('Y-m-t');
} elseif ($range === 'all') {
    $date_from = '';
    $date_to = '';
}

// Xây dựng điều kiện truy vấn
$where = ["a.staff_id = :sid", "a.status = 'completed'"];
$params = [':sid' => $my_staff_id];

if (!empty($date_from)) {
    $where[] = "a.appointment_date >= :date_from";
    $params[':date_from'] = $date_from;
}
if (!empty($date_to)) {
    $where[] = "a.appointment_date <= :date_to";
    $params[':date_to'] = $date_to;
}

$where_sql = implode(' AND ', $where);

// Xử lý Xuất file Excel (.xls) hoặc CSV nếu có yêu cầu (F7.4)
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    try {
        $export_stmt = $pdo->prepare("
            SELECT 
                a.id,
                a.appointment_date,
                a.appointment_time,
                a.customer_name,
                a.customer_phone,
                COALESCE((
                    SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                    FROM appointment_services aps
                    JOIN services srv ON aps.service_id = srv.id
                    WHERE aps.appointment_id = a.id
                ), s.name, 'Dịch vụ Salon') as service_name,
                a.total_price,
                r.rating as review_rating
            FROM appointments a
            LEFT JOIN services s ON a.service_id = s.id
            LEFT JOIN reviews r ON a.id = r.appointment_id AND r.status = 'approved'
            WHERE $where_sql
            ORDER BY a.appointment_date DESC, a.appointment_time DESC
        ");
        $export_stmt->execute($params);
        $rows = $export_stmt->fetchAll(PDO::FETCH_ASSOC);

        $filename = "nang_suat_tho_" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $my_name) . "_" . date('Ymd_His') . ".xls";
        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header("Pragma: no-cache");
        header("Expires: 0");

        echo "\xEF\xBB\xBF"; // UTF-8 BOM
        echo "<table border='1'>";
        echo "<tr style='background-color: #0d6efd; color: #ffffff;'>";
        echo "<th>Mã Đơn</th>";
        echo "<th>Ngày</th>";
        echo "<th>Giờ</th>";
        echo "<th>Khách Hàng</th>";
        echo "<th>SĐT</th>";
        echo "<th>Dịch Vụ</th>";
        echo "<th>Doanh Thu (VNĐ)</th>";
        echo "<th>Đánh Giá</th>";
        echo "<th>Hoa Hồng Tạm Tính 10% (VNĐ)</th>";
        echo "</tr>";

        $sum_revenue = 0;
        foreach ($rows as $r) {
            $sum_revenue += (float)$r['total_price'];
            $comm = (float)$r['total_price'] * 0.10;
            echo "<tr>";
            echo "<td>#" . $r['id'] . "</td>";
            echo "<td>" . $r['appointment_date'] . "</td>";
            echo "<td>" . $r['appointment_time'] . "</td>";
            echo "<td>" . htmlspecialchars($r['customer_name'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($r['customer_phone'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($r['service_name'] ?? '') . "</td>";
            echo "<td>" . number_format($r['total_price'], 0, ',', '.') . "</td>";
            echo "<td>" . ($r['review_rating'] ? $r['review_rating'] . ' sao' : 'Chưa có') . "</td>";
            echo "<td>" . number_format($comm, 0, ',', '.') . "</td>";
            echo "</tr>";
        }
        echo "<tr style='font-weight: bold; background-color: #e9ecef;'>";
        echo "<td colspan='6' align='right'>TỔNG CỘNG:</td>";
        echo "<td>" . number_format($sum_revenue, 0, ',', '.') . "</td>";
        echo "<td></td>";
        echo "<td>" . number_format($sum_revenue * 0.10, 0, ',', '.') . "</td>";
        echo "</tr>";
        echo "</table>";
        exit;
    } catch (PDOException $e) {
        die('Lỗi xuất báo cáo: ' . $e->getMessage());
    }
}

// Thống kê tổng hợp & Danh sách hiển thị
try {
    $stat_sql = "
        SELECT 
            COUNT(a.id) as total_completed,
            COALESCE(SUM(a.total_price), 0) as total_revenue
        FROM appointments a
        WHERE $where_sql
    ";
    $stat_stmt = $pdo->prepare($stat_sql);
    $stat_stmt->execute($params);
    $stats = $stat_stmt->fetch();

    $total_completed = (int)($stats['total_completed'] ?? 0);
    $total_revenue = (float)($stats['total_revenue'] ?? 0);
    $est_commission = $total_revenue * 0.10; // 10% hoa hồng kỹ thuật viên

    // Đánh giá trung bình của thợ
    $rev_stmt = $pdo->prepare("
        SELECT COALESCE(AVG(rating), 0.0) as avg_rating, COUNT(id) as total_reviews
        FROM reviews 
        WHERE staff_id = :sid AND status = 'approved'
    ");
    $rev_stmt->execute([':sid' => $my_staff_id]);
    $rev_data = $rev_stmt->fetch();
    $total_reviews = (int)$rev_data['total_reviews'];
    $avg_rating = ($total_reviews > 0) ? round((float)$rev_data['avg_rating'], 1) : 0.0;

    // Danh sách các đơn hoàn tất (hỗ trợ đơn Combo nhiều dịch vụ)
    $list_sql = "
        SELECT 
            a.id,
            a.appointment_date,
            a.appointment_time,
            a.customer_name,
            a.customer_phone,
            COALESCE((
                SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                FROM appointment_services aps
                JOIN services srv ON aps.service_id = srv.id
                WHERE aps.appointment_id = a.id
            ), s.name, 'Dịch vụ Salon') as service_name,
            a.total_price,
            r.rating as review_rating,
            r.comment as review_comment
        FROM appointments a
        LEFT JOIN services s ON a.service_id = s.id
        LEFT JOIN reviews r ON a.id = r.appointment_id AND r.status = 'approved'
        WHERE $where_sql
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
    ";
    $list_stmt = $pdo->prepare($list_sql);
    $list_stmt->execute($params);
    $appointments = $list_stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $total_completed = 0;
    $total_revenue = 0;
    $est_commission = 0;
    $avg_rating = 0.0;
    $total_reviews = 0;
    $appointments = [];
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Năng Suất & Đối Soát Hoa Hồng - Chuyên Viên - <?= htmlspecialchars($cfg_salon_name) ?></title>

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
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.06);
        }
        .table-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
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
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh Giá Của Khách
                </a>
                <a class="nav-link text-white fw-semibold active" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Năng Suất Cá Nhân
                </a>
                <a class="nav-link text-white-50" href="services.php">
                    <i class="bi bi-scissors me-1"></i> Bảng Dịch Vụ & Giá
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <span class="text-white-50 small d-none d-md-inline">
                    <i class="bi bi-person-circle me-1"></i>
                    <strong><?= htmlspecialchars($my_name) ?></strong> (<?= htmlspecialchars($my_position) ?>)
                </span>
                <a href="../index.php" class="btn btn-sm btn-outline-light" title="Về trang chủ website">
                    <i class="bi bi-globe me-1"></i> Trang Chủ
                </a>
                <a href="../pages/logout.php" class="btn btn-sm btn-danger">
                    <i class="bi bi-box-arrow-right me-1"></i> Đăng xuất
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
                            Tài khoản <strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong> hiện chưa được gán với hồ sơ thợ nào trong hệ thống nên chưa có số liệu phân công hay doanh thu. 
                            Vui lòng liên hệ Quản trị viên (Admin) vào mục <strong>Quản lý Tài khoản (<code>/admin/users.php</code>)</strong> để chọn <em>"Liên Kết Hồ Sơ Thợ"</em> cho tài khoản của bạn.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- HEADER & FILTER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-graph-up-arrow text-primary me-2"></i>Báo Cáo Năng Suất & Đối Soát Hoa Hồng
                </h3>
                <p class="text-muted mb-0 small">
                    Theo dõi số lượt phục vụ hoàn tất, tổng giá trị dịch vụ đã làm và ước tính hoa hồng (F7.4)
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2 align-items-center">
                <!-- Bộ lọc nhanh -->
                <div class="btn-group" role="group">
                    <a href="?range=today" class="btn btn-sm <?= $range === 'today' ? 'btn-primary' : 'btn-outline-secondary' ?>">Hôm Nay</a>
                    <a href="?range=this_week" class="btn btn-sm <?= $range === 'this_week' ? 'btn-primary' : 'btn-outline-secondary' ?>">Tuần Này</a>
                    <a href="?range=this_month" class="btn btn-sm <?= $range === 'this_month' ? 'btn-primary' : 'btn-outline-secondary' ?>">Tháng Này</a>
                    <a href="?range=all" class="btn btn-sm <?= $range === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">Tất Cả</a>
                </div>

                <!-- Nút xuất Excel -->
                <a href="?range=<?= urlencode($range) ?>&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>&export=excel" class="btn btn-sm btn-success">
                    <i class="bi bi-file-earmark-excel me-1"></i> Xuất Excel Đối Soát
                </a>
            </div>
        </div>

        <!-- 4 THẺ THỐNG KÊ (KPIs) -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-success">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted small fw-semibold">LƯỢT PHỤC VỤ HOÀN TẤT</span>
                            <h3 class="fw-bold text-success mb-0 mt-1"><?= number_format($total_completed) ?></h3>
                            <small class="text-muted">Đơn hoàn thành đúng chuẩn</small>
                        </div>
                        <div class="bg-success-subtle text-success p-3 rounded-circle">
                            <i class="bi bi-check2-circle fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-primary">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted small fw-semibold">TỔNG GIÁ TRỊ DỊCH VỤ</span>
                            <h3 class="fw-bold text-primary mb-0 mt-1"><?= number_format($total_revenue, 0, ',', '.') ?> đ</h3>
                            <small class="text-muted">Doanh số phục vụ thực tế</small>
                        </div>
                        <div class="bg-primary-subtle text-primary p-3 rounded-circle">
                            <i class="bi bi-cash-stack fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-warning">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted small fw-semibold">HOA HỒNG TẠM TÍNH (10%)</span>
                            <h3 class="fw-bold text-warning mb-0 mt-1"><?= number_format($est_commission, 0, ',', '.') ?> đ</h3>
                            <small class="text-muted">Ước tính theo doanh số</small>
                        </div>
                        <div class="bg-warning-subtle text-warning p-3 rounded-circle">
                            <i class="bi bi-wallet2 fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card shadow-sm p-3 bg-white border-start border-4 border-info">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="text-muted small fw-semibold">ĐÁNH GIÁ KHÁCH HÀNG</span>
                            <h3 class="fw-bold <?= $total_reviews > 0 ? 'text-info' : 'text-secondary' ?> mb-0 mt-1"><?= number_format((float)$avg_rating, 1) ?> <i class="bi bi-star-fill text-warning fs-5"></i></h3>
                            <small class="text-muted"><?= $total_reviews > 0 ? 'Từ ' . number_format($total_reviews) . ' đánh giá duyệt' : 'Chưa có ai đánh giá' ?></small>
                        </div>
                        <div class="bg-info-subtle text-info p-3 rounded-circle">
                            <i class="bi bi-star-half fs-3"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BẢNG CHI TIẾT CÁC ĐƠN PHỤC VỤ HOÀN TẤT ĐỂ ĐỐI SOÁT -->
        <div class="card table-card shadow-sm bg-white">
            <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-list-check me-2 text-primary"></i>Danh Sách Đơn Phục Vụ Hoàn Tất (<?= count($appointments) ?>)
                </h6>
                <span class="badge bg-light text-muted border">
                    Khoảng thời gian: <?= !empty($date_from) ? date('d/m/Y', strtotime($date_from)) : 'Đầu kỳ' ?> - <?= !empty($date_to) ? date('d/m/Y', strtotime($date_to)) : 'Hiện tại' ?>
                </span>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-secondary small">
                            <tr>
                                <th class="ps-3" style="width: 80px;">MÃ ĐƠN</th>
                                <th style="width: 140px;">THỜI GIAN</th>
                                <th>KHÁCH HÀNG</th>
                                <th>DỊCH VỤ THỰC HIỆN</th>
                                <th class="text-end">GIÁ TRỊ ĐƠN</th>
                                <th class="text-end">HOA HỒNG (10%)</th>
                                <th class="text-center" style="width: 130px;">ĐÁNH GIÁ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($appointments)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-calendar-x fs-1 d-block mb-2 text-black-50"></i>
                                        Không có đơn hoàn tất nào trong khoảng thời gian đã chọn.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($appointments as $app): ?>
                                    <?php 
                                    $price = (float)$app['total_price'];
                                    $comm = $price * 0.10;
                                    ?>
                                    <tr>
                                        <td class="ps-3 fw-bold text-primary">
                                            #<?= $app['id'] ?>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark">
                                                <?= date('d/m/Y', strtotime($app['appointment_date'])) ?>
                                            </div>
                                            <small class="text-muted"><?= date('H:i', strtotime($app['appointment_time'])) ?></small>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($app['customer_name'] ?? 'Khách lẻ') ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($app['customer_phone'] ?? '') ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border">
                                                <i class="bi bi-scissors text-secondary me-1"></i>
                                                <?= htmlspecialchars($app['service_name'] ?? 'Dịch vụ Salon') ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-bold text-dark">
                                            <?= number_format($price, 0, ',', '.') ?> đ
                                        </td>
                                        <td class="text-end fw-bold text-success">
                                            +<?= number_format($comm, 0, ',', '.') ?> đ
                                        </td>
                                        <td class="text-center">
                                            <?php if (!empty($app['review_rating'])): ?>
                                                <div class="text-warning small" title="<?= htmlspecialchars($app['review_comment'] ?? '') ?>">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="bi bi-star<?= $i <= (int)$app['review_rating'] ? '-fill' : '' ?>"></i>
                                                    <?php endfor; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted">Chưa đánh giá</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($appointments)): ?>
                            <tfoot class="table-light fw-bold">
                                <tr>
                                    <td colspan="4" class="ps-3 text-uppercase">Tổng Cộng Kỳ Này</td>
                                    <td class="text-end text-primary"><?= number_format($total_revenue, 0, ',', '.') ?> đ</td>
                                    <td class="text-end text-success">+<?= number_format($est_commission, 0, ',', '.') ?> đ</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>