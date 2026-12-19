<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name   = get_salon_name($pdo);
$cfg_salon_slogan = get_setting($pdo, 'salon_slogan', 'Chăm sóc vẻ đẹp của bạn mỗi ngày.');

$error_message = '';
$services = [];
$categories = [];
$service_image_map = [
    'Cắt tóc' => 'images/luna_beauty_spa_service_images/images/services/cat-toc.jpg',
    'Gội đầu dưỡng sinh' => 'images/luna_beauty_spa_service_images/images/services/goi-dau-duong-sinh.jpg',
    'Chăm sóc da' => 'images/luna_beauty_spa_service_images/images/services/cham-soc-da.jpg',
    'Nhuộm tóc' => 'images/luna_beauty_spa_service_images/images/services/nhuom-toc.jpg',
    'Massage thư giãn' => 'images/luna_beauty_spa_service_images/images/services/massage-thu-gian.jpg',
    'Chăm sóc tóc' => 'images/luna_beauty_spa_service_images/images/services/cham-soc-toc.jpg',
];

// Tham số lọc từ URL (nếu có)
$selected_cat = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$keyword = trim($_GET['q'] ?? '');

try {
    // 1. Lấy danh sách danh mục đang hoạt động
    $cat_stmt = $pdo->query("SELECT id, name, icon, description FROM categories WHERE status = 1 ORDER BY id ASC");
    $categories = $cat_stmt->fetchAll();

    // 2. Lấy danh sách dịch vụ kèm tên danh mục (ẩn dịch vụ nếu danh mục đang ẩn)
    $sql = "SELECT s.*, c.name AS category_name, c.icon AS category_icon 
            FROM services s 
            LEFT JOIN categories c ON s.category_id = c.id 
            WHERE s.status = 1 AND (s.category_id IS NULL OR c.status = 1)";
    $params = [];

    if ($selected_cat > 0) {
        $sql .= " AND s.category_id = :cat";
        $params[':cat'] = $selected_cat;
    }

    if (!empty($keyword)) {
        $sql .= " AND (s.name LIKE :kw OR s.description LIKE :kw)";
        $params[':kw'] = '%' . $keyword . '%';
    }

    $sql .= " ORDER BY s.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error_message = 'Không thể tải danh mục dịch vụ lúc này. Vui lòng kiểm tra lại kết nối cơ sở dữ liệu.';
}

// Hàm hỗ trợ icon theo tên hoặc category
function getServiceIcon($name, $catIcon = null) {
    if (!empty($catIcon)) {
        return $catIcon;
    }
    if (empty($name)) {
        return '✨';
    }

    $keywords = [
        '🧴' => ['gội', 'Gội', 'dưỡng sinh', 'Dưỡng sinh'],
        '💇' => ['nhuộm', 'Nhuộm', 'uốn', 'Uốn', 'duỗi', 'Duỗi'],
        '✂️' => ['cắt', 'Cắt', 'tóc', 'Tóc', 'tạo kiểu'],
        '💆‍♀️' => ['massage', 'Massage', 'thư giãn', 'Thư giãn'],
        '💆' => ['da', 'Da', 'mặt', 'Mặt', 'spa', 'Spa'],
    ];

    foreach ($keywords as $icon => $words) {
        foreach ($words as $word) {
            if (str_contains($name, $word)) {
                return $icon;
            }
        }
    }

    return '✨';
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Danh mục dịch vụ và bảng giá tại <?= htmlspecialchars($cfg_salon_name) ?>">
    <title>Dịch vụ & Bảng giá - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">
    <link rel="icon" type="image/png" href="../images/Bi%E1%BB%83u%20t%C6%B0%E1%BB%A3ng%20Spa%20Sang%20Tr%E1%BB%8Dng%20Ch%E1%BB%AF%20L.png">

    <style>
        .filter-btn {
            border-radius: 50rem;
            padding: 8px 20px;
            font-weight: 500;
            transition: all 0.25s ease;
        }
        .filter-btn.active, .filter-btn:hover {
            box-shadow: 0 4px 12px rgba(176, 125, 56, 0.25);
        }
        .service-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border-radius: 16px;
        }
        .service-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.1) !important;
        }
        .category-badge {
            font-size: 0.8rem;
            letter-spacing: 0.3px;
        }
    </style>
</head>

<body>

    <!-- =========================
         NAVBAR
    ========================== -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'services';
    require __DIR__ . '/../includes/navbar.php';
    ?>


    <!-- =========================
         HEADER
    ========================== -->
    <section class="page-header py-5 bg-light text-center border-bottom">
        <div class="container">
            <p class="text-primary fw-bold mb-1"><i class="bi bi-stars me-1"></i> BẢNG GIÁ DỊCH VỤ</p>
            <h1 class="fw-bold">Khám phá Dịch vụ Làm đẹp</h1>
            <p class="text-muted col-lg-7 mx-auto">
                Quy trình chăm sóc tóc, da và thư giãn chuyên sâu với đội ngũ chuyên viên tay nghề cao và công nghệ hiện đại.
            </p>

            <!-- THANH TÌM KIẾM (F1.2) -->
            <div class="row justify-content-center mt-4">
                <div class="col-md-7 col-lg-5">
                    <form method="GET" action="services.php" class="input-group shadow-sm">
                        <?php if ($selected_cat > 0): ?>
                            <input type="hidden" name="cat" value="<?= $selected_cat ?>">
                        <?php endif; ?>
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input 
                            type="text" 
                            name="q" 
                            id="serviceSearchInput"
                            class="form-control border-start-0 ps-0" 
                            placeholder="Tìm tên dịch vụ (cắt, gội, spa, nhuộm...)"
                            value="<?= htmlspecialchars($keyword) ?>"
                        >
                        <?php if (!empty($keyword)): ?>
                            <a href="services.php<?= $selected_cat > 0 ? '?cat='.$selected_cat : '' ?>" class="btn btn-outline-secondary">Xóa tìm</a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-primary px-4">Tìm kiếm</button>
                    </form>
                </div>
            </div>
        </div>
    </section>


    <!-- =========================
         SERVICES & CATEGORIES (F1.1 & F1.2)
    ========================== -->
    <section class="section-padding">
        <div class="container">

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger text-center" role="alert">
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>

            <!-- BỘ LỌC THEO DANH MỤC (TABS CATEGORY) -->
            <?php if (!empty($categories)): ?>
                <div class="d-flex flex-wrap justify-content-center gap-2 mb-5">
                    <a 
                        href="services.php<?= !empty($keyword) ? '?q='.urlencode($keyword) : '' ?>" 
                        class="btn filter-btn <?= $selected_cat === 0 ? 'btn-primary active' : 'btn-outline-secondary' ?>"
                    >
                        ✨ Tất cả dịch vụ
                    </a>
                    <?php foreach ($categories as $cat): ?>
                        <a 
                            href="services.php?cat=<?= $cat['id'] ?><?= !empty($keyword) ? '&q='.urlencode($keyword) : '' ?>" 
                            class="btn filter-btn <?= $selected_cat === (int)$cat['id'] ? 'btn-primary active' : 'btn-outline-secondary' ?>"
                        >
                            <?= $cat['icon'] ?> <?= htmlspecialchars($cat['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- THÔNG BÁO KẾT QUẢ TÌM KIẾM -->
            <?php if (!empty($keyword) || $selected_cat > 0): ?>
                <div class="d-flex justify-content-between align-items-center mb-4 pb-2 border-bottom">
                    <span class="text-muted">
                        Tìm thấy <strong><?= count($services) ?></strong> dịch vụ phù hợp
                        <?php if (!empty($keyword)): ?> với từ khóa "<em><?= htmlspecialchars($keyword) ?></em>"<?php endif; ?>
                    </span>
                    <a href="services.php" class="text-decoration-none small text-danger">
                        <i class="bi bi-x-circle me-1"></i> Xóa tất cả bộ lọc
                    </a>
                </div>
            <?php endif; ?>

            <!-- GRID DANH SÁCH DỊCH VỤ -->
            <div class="row g-4" id="servicesGrid">

                <?php if (empty($services)): ?>
                    <div class="col-12 text-center py-5">
                        <div class="alert alert-light border shadow-sm d-inline-block px-5 py-4">
                            <i class="bi bi-emoji-neutral text-muted display-4 d-block mb-3"></i>
                            <h5 class="fw-bold mb-2">Không tìm thấy dịch vụ nào!</h5>
                            <p class="text-muted mb-3">Vui lòng thử tìm với từ khóa khác hoặc chuyển danh mục.</p>
                            <a href="services.php" class="btn btn-outline-primary btn-sm">Xem tất cả dịch vụ</a>
                        </div>
                    </div>
                <?php else: ?>

                    <?php foreach ($services as $service): ?>
                        <?php
                            $service_image = trim((string)($service['image'] ?? ''));
                            if ($service_image === '') {
                                $service_image = $service_image_map[$service['name']] ?? '';
                            }
                            if ($service_image !== '' && !file_exists(__DIR__ . '/../' . $service_image)) {
                                $service_image = '';
                            }
                        ?>
                        <div class="col-md-6 col-lg-4 service-item">
                            <div class="card service-card h-100 border-0 shadow-sm">
                                <?php if ($service_image !== ''): ?>
                                    <img src="../<?= htmlspecialchars($service_image, ENT_QUOTES, 'UTF-8') ?>" alt="Dịch vụ <?= htmlspecialchars($service['name'], ENT_QUOTES, 'UTF-8') ?>" class="service-card-image" loading="lazy">
                                <?php endif; ?>
                                <div class="card-body p-4 d-flex flex-column">

                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div class="service-icon">
                                            <?= getServiceIcon($service['name'], $service['category_icon'] ?? null) ?>
                                        </div>
                                        <?php if (!empty($service['category_name'])): ?>
                                            <span class="badge bg-light text-primary border border-primary-subtle category-badge py-2 px-3">
                                                <?= htmlspecialchars($service['category_name']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h4 class="fw-bold service-title mb-2">
                                        <?= htmlspecialchars($service['name']) ?>
                                    </h4>

                                    <p class="text-muted small flex-grow-1 service-desc mb-3">
                                        <?= htmlspecialchars($service['description'] ?? 'Dịch vụ chăm sóc và tạo kiểu tóc chuyên nghiệp.') ?>
                                    </p>

                                    <div class="p-3 bg-light rounded-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="text-muted small"><i class="bi bi-tag me-1"></i> Giá dịch vụ:</span>
                                            <span class="text-primary fw-bold fs-5">
                                                <?= number_format((float)$service['price'], 0, ',', '.') ?> đ
                                            </span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="text-muted small"><i class="bi bi-clock me-1"></i> Thời lượng:</span>
                                            <span class="text-dark fw-semibold small">
                                                <?= (int)$service['duration'] ?> phút
                                            </span>
                                        </div>
                                    </div>

                                    <!-- NÚT XEM CHI TIẾT (F1.3) VÀ ĐẶT LỊCH -->
                                    <div class="d-flex gap-2 mt-auto">
                                        <button 
                                            type="button" 
                                            class="btn btn-outline-secondary w-50 view-detail-btn"
                                            data-id="<?= $service['id'] ?>"
                                            data-name="<?= htmlspecialchars($service['name']) ?>"
                                            data-category="<?= htmlspecialchars($service['category_name'] ?? 'Dịch vụ tiêu chuẩn') ?>"
                                            data-price="<?= number_format((float)$service['price'], 0, ',', '.') ?> VNĐ"
                                            data-duration="<?= (int)$service['duration'] ?> phút"
                                            data-desc="<?= htmlspecialchars($service['description'] ?? '') ?>"
                                            data-icon="<?= getServiceIcon($service['name'], $service['category_icon'] ?? null) ?>"
                                        >
                                            <i class="bi bi-info-circle me-1"></i> Chi tiết
                                        </button>

                                        <a href="booking.php?service_id=<?= (int)$service['id'] ?>" class="btn btn-primary w-50">
                                            <i class="bi bi-calendar-plus me-1"></i> Đặt lịch
                                        </a>
                                    </div>

                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>
    </section>


    <!-- ==========================================
         MODAL XEM CHI TIẾT DỊCH VỤ (F1.3)
    =========================================== -->
    <div class="modal fade" id="serviceDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-light border-0 pb-0">
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2" id="modalCategory">
                        Danh mục
                    </span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4 pt-2">
                    <div class="text-center my-3">
                        <div class="display-3 mb-2" id="modalIcon">✨</div>
                        <h3 class="fw-bold" id="modalTitle">Tên dịch vụ</h3>
                    </div>

                    <div class="row g-2 p-3 bg-light rounded-3 my-3 text-center">
                        <div class="col-6 border-end">
                            <small class="text-muted d-block">Giá niêm yết</small>
                            <span class="text-primary fw-bold fs-5" id="modalPrice">0 đ</span>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block">Thời gian thực hiện</small>
                            <span class="text-dark fw-bold fs-5" id="modalDuration">0 phút</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <h6 class="fw-bold text-dark mb-2"><i class="bi bi-card-text text-primary me-2"></i>Mô tả dịch vụ:</h6>
                        <p class="text-muted mb-0" id="modalDesc"></p>
                    </div>

                    <div class="p-3 bg-primary-subtle rounded-3 text-primary small mb-2">
                        <i class="bi bi-check-circle-fill me-1"></i> <strong>Lưu ý:</strong> Vui lòng có mặt trước giờ hẹn từ 5-10 phút để được phục vụ chu đáo nhất.
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                    <a href="booking.php" id="modalBookingBtn" class="btn btn-primary px-4">
                        <i class="bi bi-calendar-check me-1"></i> Đặt Lịch Dịch Vụ Này
                    </a>
                </div>
            </div>
        </div>
    </div>


    <!-- =========================
         FOOTER
    ========================== -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>


    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../js/main.js"></script>

    <!-- SCRIPT CHI TIẾT DỊCH VỤ MODAL (F1.3) -->
    <script>
        document.querySelectorAll('.view-detail-btn').forEach(button => {
            button.addEventListener('click', function() {
                const id = this.dataset.id;
                const name = this.dataset.name;
                const category = this.dataset.category;
                const price = this.dataset.price;
                const duration = this.dataset.duration;
                const desc = this.dataset.desc || 'Quy trình tiêu chuẩn, sử dụng các sản phẩm chính hãng cao cấp mang lại cảm giác thoải mái và an toàn.';
                const icon = this.dataset.icon;

                document.getElementById('modalTitle').textContent = name;
                document.getElementById('modalCategory').textContent = category;
                document.getElementById('modalPrice').textContent = price;
                document.getElementById('modalDuration').textContent = duration;
                document.getElementById('modalDesc').textContent = desc;
                document.getElementById('modalIcon').textContent = icon;
                document.getElementById('modalBookingBtn').href = 'booking.php?service_id=' + id;

                const detailModal = new bootstrap.Modal(document.getElementById('serviceDetailModal'));
                detailModal.show();
            });
        });
    </script>

</body>

</html>
