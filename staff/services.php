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

// Lọc theo danh mục dịch vụ
$category_id = (int)($_GET['category_id'] ?? 0);
$search = trim($_GET['search'] ?? '');

$where = ["s.status = 1"];
$params = [];

if ($category_id > 0) {
    $where[] = "s.category_id = :cat_id";
    $params[':cat_id'] = $category_id;
}
if (!empty($search)) {
    $where[] = "(s.name LIKE :s OR s.description LIKE :s)";
    $params[':s'] = "%$search%";
}

$where_sql = implode(' AND ', $where);

try {
    // Lấy danh mục
    $cats_stmt = $pdo->query("SELECT * FROM categories ORDER BY name ASC");
    $categories = $cats_stmt->fetchAll();

    // Lấy danh sách dịch vụ đang phục vụ
    $sql = "
        SELECT s.*, c.name as category_name 
        FROM services s
        LEFT JOIN categories c ON s.category_id = c.id
        WHERE $where_sql
        ORDER BY c.name ASC, s.name ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $categories = [];
    $services = [];
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bảng Dịch Vụ & Giá - Chuyên Viên - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <style>
        body {
            background-color: #f8f9fa;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .service-card {
            border: none;
            border-radius: 12px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .service-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.08);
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
                <a class="nav-link text-white-50" href="analytics.php">
                    <i class="bi bi-graph-up-arrow me-1"></i> Năng Suất Cá Nhân
                </a>
                <a class="nav-link text-white fw-semibold active" href="services.php">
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

        <!-- HEADER & FILTER -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold mb-1">
                    <i class="bi bi-scissors text-primary me-2"></i>Bảng Dịch Vụ & Giá (Tra Cứu Kỹ Thuật Viên)
                </h3>
                <p class="text-muted mb-0 small">
                    Xem thời lượng thực hiện, chi phí và quy trình dịch vụ để tư vấn khách hàng (Chỉ xem - Quyền F1.1)
                </p>
            </div>

            <!-- SEARCH & FILTER -->
            <form method="GET" class="d-flex flex-wrap gap-2">
                <div class="input-group" style="max-width: 260px;">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Tìm tên dịch vụ..." value="<?= htmlspecialchars($search) ?>">
                </div>

                <select name="category_id" class="form-select" style="max-width: 200px;" onchange="this.form.submit()">
                    <option value="0">-- Tất cả danh mục --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $category_id === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-primary">Lọc</button>
                <?php if (!empty($search) || $category_id > 0): ?>
                    <a href="services.php" class="btn btn-outline-secondary">Xóa lọc</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- DANH SÁCH DỊCH VỤ DẠNG GRID CARDS -->
        <div class="row g-4">
            <?php if (empty($services)): ?>
                <div class="col-12 text-center py-5">
                    <i class="bi bi-emoji-neutral fs-1 text-muted d-block mb-2"></i>
                    <p class="text-muted">Không tìm thấy dịch vụ nào phù hợp với tìm kiếm của bạn.</p>
                </div>
            <?php else: ?>
                <?php foreach ($services as $s): ?>
                    <div class="col-md-6 col-lg-4 col-xl-3">
                        <div class="card service-card shadow-sm h-100 bg-white">
                            <?php if (!empty($s['image'])): ?>
                                <img src="../<?= htmlspecialchars($s['image']) ?>" class="card-img-top" alt="<?= htmlspecialchars($s['name']) ?>" style="height: 180px; object-fit: cover;">
                            <?php else: ?>
                                <div class="bg-light text-center py-5 text-muted border-bottom" style="height: 180px;">
                                    <i class="bi bi-scissors fs-1 text-secondary"></i>
                                </div>
                            <?php endif; ?>
                            
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                        <?= htmlspecialchars($s['category_name'] ?? 'Dịch vụ') ?>
                                    </span>
                                    <span class="text-muted small">
                                        <i class="bi bi-clock me-1"></i><?= (int)$s['duration'] ?> phút
                                    </span>
                                </div>

                                <h5 class="card-title fw-bold text-dark mb-2"><?= htmlspecialchars($s['name']) ?></h5>
                                <p class="card-text text-muted small flex-grow-1">
                                    <?= nl2br(htmlspecialchars($s['description'] ?? 'Chưa có mô tả chi tiết cho dịch vụ này.')) ?>
                                </p>

                                <div class="pt-3 border-top mt-auto d-flex justify-content-between align-items-center">
                                    <span class="text-muted small">Đơn giá niêm yết:</span>
                                    <span class="fs-5 fw-bold text-danger">
                                        <?= number_format((float)$s['price'], 0, ',', '.') ?> đ
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>