<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';

// Xử lý các thao tác POST cho Dịch vụ & Danh mục (M1 - F1.4, F1.5)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // ==========================================
    // 1. DỊCH VỤ: THÊM MỚI (F1.5)
    // ==========================================
    if ($action === 'create_service') {
        $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price       = (float)($_POST['price'] ?? 0);
        $duration    = (int)($_POST['duration'] ?? 0);
        $status      = isset($_POST['status']) ? 1 : 0;

        if (empty($name) || $price < 0 || $duration <= 0) {
            $message = 'Vui lòng nhập tên dịch vụ, giá tiền hợp lệ và thời lượng lớn hơn 0.';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO services (category_id, name, description, price, duration, status) 
                     VALUES (:category_id, :name, :description, :price, :duration, :status)"
                );
                $stmt->execute([
                    ':category_id' => $category_id,
                    ':name'        => $name,
                    ':description' => !empty($description) ? $description : null,
                    ':price'       => $price,
                    ':duration'    => $duration,
                    ':status'      => $status
                ]);
                $message = "Đã thêm mới dịch vụ \"$name\" thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Có lỗi xảy ra khi thêm dịch vụ: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 2. DỊCH VỤ: CẬP NHẬT (F1.5)
    // ==========================================
    elseif ($action === 'update_service') {
        $id          = (int)($_POST['id'] ?? 0);
        $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price       = (float)($_POST['price'] ?? 0);
        $duration    = (int)($_POST['duration'] ?? 0);
        $status      = isset($_POST['status']) ? 1 : 0;

        if ($id <= 0 || empty($name) || $price < 0 || $duration <= 0) {
            $message = 'Dữ liệu cập nhật dịch vụ không hợp lệ.';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE services 
                     SET category_id = :category_id, name = :name, description = :description, 
                         price = :price, duration = :duration, status = :status 
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':category_id' => $category_id,
                    ':name'        => $name,
                    ':description' => !empty($description) ? $description : null,
                    ':price'       => $price,
                    ':duration'    => $duration,
                    ':status'      => $status,
                    ':id'          => $id
                ]);
                $message = "Đã cập nhật thông tin dịch vụ #$id thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi cập nhật dịch vụ: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 3. DỊCH VỤ: BẬT / TẮT TRẠNG THÁI (TOGGLE)
    // ==========================================
    elseif ($action === 'toggle_service_status') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE services SET status = IF(status = 1, 0, 1) WHERE id = :id");
                $stmt->execute([':id' => $id]);
                $message = "Đã đổi trạng thái hiển thị của dịch vụ #$id!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi đổi trạng thái dịch vụ.';
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 4. DỊCH VỤ: XÓA DỊCH VỤ
    // ==========================================
    elseif ($action === 'delete_service') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $check_stmt = $pdo->prepare(
                    "SELECT COUNT(DISTINCT a.id)
                     FROM appointments a
                     LEFT JOIN appointment_services aps ON aps.appointment_id = a.id
                     WHERE a.service_id = :id1 OR aps.service_id = :id2"
                );
                $check_stmt->execute([':id1' => $id, ':id2' => $id]);
                $appointment_count = (int)$check_stmt->fetchColumn();

                if ($appointment_count > 0) {
                    $message = "Không thể xóa dịch vụ #$id vì đã có $appointment_count lịch hẹn liên kết. Vui lòng chọn \"Ẩn\" thay vì xóa!";
                    $message_type = 'warning';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM services WHERE id = :id");
                    $stmt->execute([':id' => $id]);
                    $message = "Đã xóa dịch vụ #$id thành công!";
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi xóa dịch vụ: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 5. DANH MỤC: THÊM MỚI (F1.4)
    // ==========================================
    elseif ($action === 'create_category') {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $icon        = trim($_POST['icon'] ?? '✨');
        $status      = isset($_POST['status']) ? 1 : 0;

        if (empty($name)) {
            $message = 'Vui lòng nhập tên danh mục nhóm dịch vụ.';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO categories (name, description, icon, status) 
                     VALUES (:name, :description, :icon, :status)"
                );
                $stmt->execute([
                    ':name'        => $name,
                    ':description' => !empty($description) ? $description : null,
                    ':icon'        => !empty($icon) ? $icon : '✨',
                    ':status'      => $status
                ]);
                $message = "Đã thêm mới danh mục \"$name\" thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi thêm danh mục: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 6. DANH MỤC: CẬP NHẬT (F1.4)
    // ==========================================
    elseif ($action === 'update_category') {
        $id          = (int)($_POST['id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $icon        = trim($_POST['icon'] ?? '✨');
        $status      = isset($_POST['status']) ? 1 : 0;

        if ($id <= 0 || empty($name)) {
            $message = 'Dữ liệu danh mục không hợp lệ.';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE categories 
                     SET name = :name, description = :description, icon = :icon, status = :status 
                     WHERE id = :id"
                );
                $stmt->execute([
                    ':name'        => $name,
                    ':description' => !empty($description) ? $description : null,
                    ':icon'        => !empty($icon) ? $icon : '✨',
                    ':status'      => $status,
                    ':id'          => $id
                ]);
                $message = "Đã cập nhật danh mục #$id thành công!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi cập nhật danh mục.';
                $message_type = 'danger';
            }
        }
    }

    // ==========================================
    // 7. DANH MỤC: XÓA (F1.4)
    // ==========================================
    elseif ($action === 'delete_category') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $check_services = $pdo->prepare("SELECT COUNT(*) FROM services WHERE category_id = :id");
                $check_services->execute([':id' => $id]);
                $count = (int)$check_services->fetchColumn();

                if ($count > 0) {
                    $message = "Không thể xóa danh mục #$id vì đang có $count dịch vụ trực thuộc. Bạn hãy chuyển hoặc xóa các dịch vụ này trước!";
                    $message_type = 'warning';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = :id");
                    $stmt->execute([':id' => $id]);
                    $message = "Đã xóa danh mục #$id thành công!";
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = 'Lỗi khi xóa danh mục: ' . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// Lấy danh sách toàn bộ danh mục để hiển thị tab và dropdown
try {
    $categories_list = $pdo->query(
        "SELECT c.*, COUNT(s.id) AS service_count 
         FROM categories c 
         LEFT JOIN services s ON c.id = s.category_id 
         GROUP BY c.id 
         ORDER BY c.id ASC"
    )->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $categories_list = [];
}

// =========================================================================
// XỬ LÝ QUY CHUẨN .SKILL: TÌM KIẾM, LỌC, SẮP XẾP & PHÂN TRANG CHO DỊCH VỤ
// =========================================================================
$search_keyword = trim($_GET['q'] ?? '');
$filter_category = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$filter_status = isset($_GET['status']) && $_GET['status'] !== '' ? (int)$_GET['status'] : -1;
$sort_by = trim($_GET['sort'] ?? 'id_desc');
$per_page_param = trim($_GET['limit'] ?? '10'); // 10, 20, 50, all
$page = max(1, (int)($_GET['page'] ?? 1));

// Xây dựng câu lệnh WHERE
$where_clauses = ["1=1"];
$params = [];

if (!empty($search_keyword)) {
    $where_clauses[] = "(s.name LIKE :kw OR s.description LIKE :kw)";
    $params[':kw'] = '%' . $search_keyword . '%';
}
if ($filter_category > 0) {
    $where_clauses[] = "s.category_id = :cat_id";
    $params[':cat_id'] = $filter_category;
}
if ($filter_status === 0 || $filter_status === 1) {
    $where_clauses[] = "s.status = :stat";
    $params[':stat'] = $filter_status;
}
$where_sql = implode(' AND ', $where_clauses);

// Sắp xếp
$order_sql = match ($sort_by) {
    'name_asc'   => 's.name ASC',
    'price_asc'  => 's.price ASC',
    'price_desc' => 's.price DESC',
    'dur_asc'    => 's.duration ASC',
    'dur_desc'   => 's.duration DESC',
    default      => 's.id DESC'
};

// Đếm tổng số bản ghi thỏa điều kiện
try {
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM services s WHERE $where_sql");
    $count_stmt->execute($params);
    $total_records = (int)$count_stmt->fetchColumn();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $total_records = 0;
}

// Phân trang
$limit = 10;
$total_pages = 1;
$offset = 0;

if ($per_page_param === 'all') {
    $limit = $total_records > 0 ? $total_records : 1000;
    $total_pages = 1;
    $offset = 0;
} else {
    $limit = in_array((int)$per_page_param, [10, 20, 50], true) ? (int)$per_page_param : 10;
    $total_pages = max(1, (int)ceil($total_records / $limit));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $limit;
}

// Truy vấn danh sách dịch vụ trang hiện tại
try {
    $sql_services = "SELECT s.*, c.name AS category_name, c.icon AS category_icon,
                            (SELECT COUNT(DISTINCT a.id)
                             FROM appointments a
                             LEFT JOIN appointment_services aps ON aps.appointment_id = a.id
                             WHERE a.service_id = s.id OR aps.service_id = s.id) AS appointment_count
                     FROM services s 
                     LEFT JOIN categories c ON s.category_id = c.id 
                     WHERE $where_sql 
                     ORDER BY $order_sql 
                     LIMIT $limit OFFSET $offset";
    $stmt_services = $pdo->prepare($sql_services);
    $stmt_services->execute($params);
    $services = $stmt_services->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $services = [];
}

// Thống kê nhanh thẻ đầu trang
try {
    $stat_total    = (int)$pdo->query("SELECT COUNT(*) FROM services")->fetchColumn();
    $stat_active   = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE status = 1")->fetchColumn();
    $stat_inactive = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE status = 0")->fetchColumn();
    $stat_cat      = count($categories_list);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $stat_total = $stat_active = $stat_inactive = $stat_cat = 0;
}

// Hàm hỗ trợ build URL giữ nguyên các query params
function buildFilterUrl($newParams = []) {
    $params = $_GET;
    foreach ($newParams as $k => $v) {
        if ($v === null) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return 'services.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Dịch vụ & Danh mục - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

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
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-3px);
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
                <a class="nav-link text-white fw-semibold active" href="services.php">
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
                <a class="nav-link text-white-50" href="settings.php">
                    <i class="bi bi-gear-fill me-1 text-warning"></i> Cấu hình
                </a>
            </div>

            <div class="ms-auto d-flex align-items-center gap-3">
                <!-- Chuông thông báo thời gian thực (M6 - F6.5) -->
                <button type="button" class="btn btn-outline-light btn-sm position-relative" id="testChimeBtn" title="Thông báo thời gian thực & Bấm để thử chuông">
                    <i class="bi bi-bell-fill text-warning"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="navbarNotifBadge" style="display:none;">0</span>
                </button>

                <span class="text-light small d-none d-md-inline">
                    Xin chào, <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong> 
                    <span class="badge bg-secondary"><?= strtoupper($_SESSION['role']) ?></span>
                </span>
                <a href="../pages/services.php" target="_blank" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-box-arrow-up-right"></i> Xem Trang Dịch vụ
                </a>
                <a href="../pages/logout.php" class="btn btn-danger btn-sm">
                    <i class="bi bi-box-arrow-right"></i> Đăng xuất
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 py-4">

        <!-- THÔNG BÁO ALERT NẾU CÓ -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TIÊU ĐỀ + NÚT THAO TÁC -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h3 class="fw-bold mb-1">Quản lý Dịch vụ & Danh mục</h3>
                <p class="text-muted mb-0">Quản trị phân loại, giá thành, thời lượng và trạng thái dịch vụ hiển thị ra khách hàng</p>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#createCategoryModal">
                    <i class="bi bi-folder-plus me-1"></i> Thêm Danh Mục
                </button>
                <button type="button" class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#createServiceModal">
                    <i class="bi bi-plus-lg me-1"></i> Thêm Dịch Vụ Mới
                </button>
            </div>
        </div>

        <!-- 4 THẺ THỐNG KÊ (STAT CARDS) -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1">TỔNG DỊCH VỤ</p>
                            <h3 class="fw-bold mb-0 text-dark"><?= $stat_total ?></h3>
                        </div>
                        <div class="fs-1 text-primary"><i class="bi bi-scissors"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-info border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1">NHÓM DANH MỤC</p>
                            <h3 class="fw-bold mb-0 text-info"><?= $stat_cat ?></h3>
                        </div>
                        <div class="fs-1 text-info"><i class="bi bi-folder-check"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-success border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1">ĐANG HIỂN THỊ</p>
                            <h3 class="fw-bold mb-0 text-success"><?= $stat_active ?></h3>
                        </div>
                        <div class="fs-1 text-success"><i class="bi bi-check-circle-fill"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white shadow-sm p-3 border-start border-secondary border-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small mb-1">ĐANG ẨN</p>
                            <h3 class="fw-bold mb-0 text-secondary"><?= $stat_inactive ?></h3>
                        </div>
                        <div class="fs-1 text-secondary"><i class="bi bi-eye-slash-fill"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABS CHUYỂN ĐỔI: DANH SÁCH DỊCH VỤ vs QUẢN LÝ DANH MỤC -->
        <ul class="nav nav-pills mb-3" id="m1Tabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active px-4" id="services-tab" data-bs-toggle="tab" data-bs-target="#services-pane" type="button" role="tab">
                    <i class="bi bi-list-stars me-1"></i> Danh Sách Dịch Vụ (<?= $total_records ?>)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link px-4" id="categories-tab" data-bs-toggle="tab" data-bs-target="#categories-pane" type="button" role="tab">
                    <i class="bi bi-folder2-open me-1"></i> Quản Lý Danh Mục (<?= count($categories_list) ?>)
                </button>
            </li>
        </ul>

        <div class="tab-content" id="m1TabsContent">

            <!-- =========================================================
                 TAB 1: DANH SÁCH DỊCH VỤ (KÈM CHUẨN .SKILL TÌM KIẾM/LỌC/PHÂN TRANG)
            ========================================================== -->
            <div class="tab-pane fade show active" id="services-pane" role="tabpanel">

                <!-- THANH CÔNG CỤ TÌM KIẾM, LỌC, SẮP XẾP (.SKILL) -->
                <div class="card bg-white border-0 shadow-sm p-3 mb-3 rounded-3">
                    <form method="GET" action="services.php" class="row g-2 align-items-center">

                        <!-- Tìm kiếm từ khóa -->
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="q" placeholder="Tìm tên hoặc mô tả..." value="<?= htmlspecialchars($search_keyword) ?>">
                            </div>
                        </div>

                        <!-- Lọc theo danh mục -->
                        <div class="col-md-3">
                            <select class="form-select" name="cat" onchange="this.form.submit()">
                                <option value="0">-- Tất cả danh mục --</option>
                                <?php foreach ($categories_list as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $filter_category === (int)$c['id'] ? 'selected' : '' ?>>
                                        <?= $c['icon'] ?> <?= htmlspecialchars($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Lọc theo trạng thái -->
                        <div class="col-md-2">
                            <select class="form-select" name="status" onchange="this.form.submit()">
                                <option value="" <?= $filter_status === -1 ? 'selected' : '' ?>>-- Trạng thái --</option>
                                <option value="1" <?= $filter_status === 1 ? 'selected' : '' ?>>Đang hiển thị</option>
                                <option value="0" <?= $filter_status === 0 ? 'selected' : '' ?>>Đang ẩn</option>
                            </select>
                        </div>

                        <!-- Sắp xếp -->
                        <div class="col-md-2">
                            <select class="form-select" name="sort" onchange="this.form.submit()">
                                <option value="id_desc" <?= $sort_by === 'id_desc' ? 'selected' : '' ?>>Mới nhất</option>
                                <option value="name_asc" <?= $sort_by === 'name_asc' ? 'selected' : '' ?>>Tên A ➔ Z</option>
                                <option value="price_asc" <?= $sort_by === 'price_asc' ? 'selected' : '' ?>>Giá: Thấp ➔ Cao</option>
                                <option value="price_desc" <?= $sort_by === 'price_desc' ? 'selected' : '' ?>>Giá: Cao ➔ Thấp</option>
                                <option value="dur_asc" <?= $sort_by === 'dur_asc' ? 'selected' : '' ?>>Thời lượng ngắn</option>
                            </select>
                        </div>

                        <!-- Số dòng / trang (.skill: 10, 20, 50, all) -->
                        <div class="col-md-2 d-flex gap-2">
                            <select class="form-select" name="limit" onchange="this.form.submit()" title="Số lượng mỗi trang">
                                <option value="10" <?= $per_page_param === '10' ? 'selected' : '' ?>>10 / trang</option>
                                <option value="20" <?= $per_page_param === '20' ? 'selected' : '' ?>>20 / trang</option>
                                <option value="50" <?= $per_page_param === '50' ? 'selected' : '' ?>>50 / trang</option>
                                <option value="all" <?= $per_page_param === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            </select>
                            <button type="submit" class="btn btn-primary" title="Lọc dữ liệu"><i class="bi bi-filter"></i></button>
                            <?php if (!empty($search_keyword) || $filter_category > 0 || $filter_status !== -1): ?>
                                <a href="services.php" class="btn btn-outline-danger" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
                            <?php endif; ?>
                        </div>

                    </form>
                </div>

                <!-- BẢNG DỮ LIỆU DỊCH VỤ -->
                <div class="card table-card bg-white">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4" style="width: 70px;">ID</th>
                                    <th>Tên dịch vụ</th>
                                    <th>Danh mục</th>
                                    <th>Giá niêm yết</th>
                                    <th>Thời lượng</th>
                                    <th>Lịch đã đặt</th>
                                    <th>Trạng thái</th>
                                    <th class="text-end pe-4" style="width: 220px;">Hành động</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($services)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-muted">
                                            <i class="bi bi-search display-5 d-block mb-2 text-secondary"></i>
                                            Không tìm thấy dịch vụ nào phù hợp với bộ lọc hiện tại.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($services as $s): ?>
                                        <tr>
                                            <td class="ps-4 fw-bold text-muted">#<?= $s['id'] ?></td>
                                            <td>
                                                <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($s['name']) ?></div>
                                                <small class="text-muted d-block text-truncate" style="max-width: 280px;">
                                                    <?= htmlspecialchars($s['description'] ?? 'Chưa có mô tả') ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if (!empty($s['category_name'])): ?>
                                                    <span class="badge bg-light text-primary border border-primary-subtle px-2 py-1">
                                                        <?= $s['category_icon'] ?? '📁' ?> <?= htmlspecialchars($s['category_name']) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border">Chưa phân loại</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="text-primary fw-bold">
                                                    <?= number_format((float)$s['price'], 0, ',', '.') ?> đ
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark border">
                                                    <i class="bi bi-clock me-1 text-muted"></i><?= (int)$s['duration'] ?> phút
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($s['appointment_count'] > 0): ?>
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                        <?= $s['appointment_count'] ?> lịch hẹn
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light text-muted border">0 lịch</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($s['status'] == 1): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                        <i class="bi bi-check-circle me-1"></i>Đang hiển thị
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                        <i class="bi bi-eye-slash me-1"></i>Đang ẩn
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-4">
                                                <div class="btn-group btn-group-sm">
                                                    <!-- Sửa -->
                                                    <button 
                                                        type="button" 
                                                        class="btn btn-outline-primary edit-service-btn"
                                                        data-id="<?= $s['id'] ?>"
                                                        data-cat="<?= $s['category_id'] ?>"
                                                        data-name="<?= htmlspecialchars($s['name']) ?>"
                                                        data-description="<?= htmlspecialchars($s['description'] ?? '') ?>"
                                                        data-price="<?= (float)$s['price'] ?>"
                                                        data-duration="<?= (int)$s['duration'] ?>"
                                                        data-status="<?= $s['status'] ?>"
                                                        title="Sửa thông tin"
                                                    >
                                                        <i class="bi bi-pencil-square"></i> Sửa
                                                    </button>

                                                    <!-- Bật / Tắt -->
                                                    <form method="POST" action="services.php" class="d-inline" onsubmit="return confirm('Bạn có muốn đổi trạng thái dịch vụ này?');">
                                                        <input type="hidden" name="action" value="toggle_service_status">
                                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                                        <button type="submit" class="btn <?= $s['status'] == 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= $s['status'] == 1 ? 'Ẩn dịch vụ' : 'Hiện dịch vụ' ?>">
                                                            <i class="bi <?= $s['status'] == 1 ? 'bi-eye-slash' : 'bi-eye' ?>"></i>
                                                            <?= $s['status'] == 1 ? 'Ẩn' : 'Hiện' ?>
                                                        </button>
                                                    </form>

                                                    <!-- Xóa -->
                                                    <form method="POST" action="services.php" class="d-inline" onsubmit="return confirm('⚠️ Cảnh báo: Bạn có chắc chắn muốn xóa dịch vụ này?');">
                                                        <input type="hidden" name="action" value="delete_service">
                                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger" title="Xóa dịch vụ">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- THANH PHÂN TRANG CHUẨN .SKILL -->
                    <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                        <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="text-muted small">
                                Hiển thị từ <strong><?= $offset + 1 ?></strong> đến <strong><?= min($offset + $limit, $total_records) ?></strong> trên tổng số <strong><?= $total_records ?></strong> dịch vụ
                            </span>
                            <nav>
                                <ul class="pagination pagination-sm mb-0">
                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= buildFilterUrl(['page' => $page - 1]) ?>">Trước</a>
                                    </li>
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                                            <a class="page-link" href="<?= buildFilterUrl(['page' => $i]) ?>"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                        <a class="page-link" href="<?= buildFilterUrl(['page' => $page + 1]) ?>">Sau</a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

            <!-- =========================================================
                 TAB 2: QUẢN LÝ DANH MỤC (F1.4)
            ========================================================== -->
            <div class="tab-pane fade" id="categories-pane" role="tabpanel">

                <div class="card table-card bg-white">
                    <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                        <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-folder-check text-primary me-2"></i>Danh sách nhóm dịch vụ</h5>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createCategoryModal">
                            <i class="bi bi-plus-lg me-1"></i> Thêm Danh Mục Mới
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4" style="width: 80px;">ID</th>
                                    <th style="width: 80px;">Icon</th>
                                    <th>Tên danh mục</th>
                                    <th>Mô tả nhóm</th>
                                    <th>Số dịch vụ trực thuộc</th>
                                    <th>Trạng thái</th>
                                    <th class="text-end pe-4" style="width: 180px;">Hành động</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($categories_list)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">Chưa có danh mục nào. Hãy bấm thêm mới!</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($categories_list as $cat): ?>
                                        <tr>
                                            <td class="ps-4 fw-bold text-muted">#<?= $cat['id'] ?></td>
                                            <td class="fs-4"><?= $cat['icon'] ?></td>
                                            <td class="fw-bold text-dark"><?= htmlspecialchars($cat['name']) ?></td>
                                            <td class="text-muted small"><?= htmlspecialchars($cat['description'] ?? 'Không có') ?></td>
                                            <td>
                                                <span class="badge bg-light text-primary border border-primary-subtle">
                                                    <?= (int)$cat['service_count'] ?> dịch vụ
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($cat['status'] == 1): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Hoạt động</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Đang ẩn</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-4">
                                                <div class="btn-group btn-group-sm">
                                                    <button 
                                                        type="button" 
                                                        class="btn btn-outline-primary edit-category-btn"
                                                        data-id="<?= $cat['id'] ?>"
                                                        data-name="<?= htmlspecialchars($cat['name']) ?>"
                                                        data-description="<?= htmlspecialchars($cat['description'] ?? '') ?>"
                                                        data-icon="<?= htmlspecialchars($cat['icon']) ?>"
                                                        data-status="<?= $cat['status'] ?>"
                                                        title="Sửa danh mục"
                                                    >
                                                        <i class="bi bi-pencil"></i> Sửa
                                                    </button>
                                                    <form method="POST" action="services.php" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn xóa danh mục này?');">
                                                        <input type="hidden" name="action" value="delete_category">
                                                        <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger" title="Xóa danh mục">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- ==========================================
         MODAL THÊM DỊCH VỤ (F1.5)
    =========================================== -->
    <div class="modal fade" id="createServiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-1"></i> Thêm Dịch Vụ Mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="services.php">
                    <input type="hidden" name="action" value="create_service">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Danh mục nhóm <span class="text-danger">*</span></label>
                            <select class="form-select" name="category_id" required>
                                <option value="">-- Chọn nhóm danh mục --</option>
                                <?php foreach ($categories_list as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= $c['icon'] ?> <?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên dịch vụ <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" placeholder="Ví dụ: Cắt tóc layer nữ" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Mô tả quy trình thực hiện</label>
                            <textarea class="form-control" name="description" rows="3" placeholder="Mô tả các bước thực hiện, sản phẩm sử dụng..."></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Giá niêm yết (VNĐ) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="price" min="0" step="1000" placeholder="150000" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Thời lượng (phút) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="duration" min="5" step="5" value="30" required>
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="createServiceStatus" checked>
                            <label class="form-check-label fw-semibold" for="createServiceStatus">Hiển thị cho khách hàng đặt lịch</label>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i> Lưu Dịch Vụ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL SỬA DỊCH VỤ (F1.5)
    =========================================== -->
    <div class="modal fade" id="editServiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i> Cập Nhật Dịch Vụ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="services.php">
                    <input type="hidden" name="action" value="update_service">
                    <input type="hidden" name="id" id="editServiceId">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Danh mục nhóm <span class="text-danger">*</span></label>
                            <select class="form-select" name="category_id" id="editServiceCat" required>
                                <option value="">-- Chọn nhóm danh mục --</option>
                                <?php foreach ($categories_list as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= $c['icon'] ?> <?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên dịch vụ <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" id="editServiceName" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold">Mô tả quy trình</label>
                            <textarea class="form-control" name="description" id="editServiceDesc" rows="3"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Giá niêm yết (VNĐ) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="price" id="editServicePrice" min="0" step="1000" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Thời lượng (phút) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="duration" id="editServiceDuration" min="5" step="5" required>
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="editServiceStatus">
                            <label class="form-check-label fw-semibold" for="editServiceStatus">Hiển thị cho khách hàng đặt lịch</label>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Cập Nhật Thay Đổi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL THÊM DANH MỤC (F1.4)
    =========================================== -->
    <div class="modal fade" id="createCategoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-folder-plus me-1"></i> Thêm Nhóm Danh Mục</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="services.php">
                    <input type="hidden" name="action" value="create_category">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên danh mục <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" placeholder="Ví dụ: Chăm Sóc Móng (Nail)" required>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">Icon (Emoji)</label>
                                <input type="text" class="form-control text-center fs-5" name="icon" value="💅" required>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label fw-bold">Mô tả ngắn</label>
                                <input type="text" class="form-control" name="description" placeholder="Mô tả nhóm dịch vụ">
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="createCatStatus" checked>
                            <label class="form-check-label fw-semibold" for="createCatStatus">Hoạt động (Hiển thị tab ngoài website)</label>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-info text-white"><i class="bi bi-save me-1"></i> Lưu Danh Mục</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ==========================================
         MODAL SỬA DANH MỤC (F1.4)
    =========================================== -->
    <div class="modal fade" id="editCategoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1"></i> Sửa Nhóm Danh Mục</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="services.php">
                    <input type="hidden" name="action" value="update_category">
                    <input type="hidden" name="id" id="editCatId">
                    <div class="modal-body p-4">

                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên danh mục <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" id="editCatName" required>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-bold">Icon (Emoji)</label>
                                <input type="text" class="form-control text-center fs-5" name="icon" id="editCatIcon" required>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label class="form-label fw-bold">Mô tả ngắn</label>
                                <input type="text" class="form-control" name="description" id="editCatDesc">
                            </div>
                        </div>

                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" name="status" id="editCatStatus">
                            <label class="form-check-label fw-semibold" for="editCatStatus">Hoạt động (Hiển thị tab ngoài website)</label>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Cập Nhật</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Script nạp dữ liệu Modal Sửa Dịch vụ & Danh mục -->
    <script>
        // Modal Sửa Dịch Vụ
        document.querySelectorAll('.edit-service-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('editServiceId').value = this.dataset.id;
                document.getElementById('editServiceCat').value = this.dataset.cat || '';
                document.getElementById('editServiceName').value = this.dataset.name;
                document.getElementById('editServiceDesc').value = this.dataset.description;
                document.getElementById('editServicePrice').value = this.dataset.price;
                document.getElementById('editServiceDuration').value = this.dataset.duration;
                document.getElementById('editServiceStatus').checked = (this.dataset.status === '1');

                const editModal = new bootstrap.Modal(document.getElementById('editServiceModal'));
                editModal.show();
            });
        });

        // Modal Sửa Danh Mục
        document.querySelectorAll('.edit-category-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('editCatId').value = this.dataset.id;
                document.getElementById('editCatName').value = this.dataset.name;
                document.getElementById('editCatDesc').value = this.dataset.description;
                document.getElementById('editCatIcon').value = this.dataset.icon;
                document.getElementById('editCatStatus').checked = (this.dataset.status === '1');

                const editCatModal = new bootstrap.Modal(document.getElementById('editCategoryModal'));
                editCatModal.show();
            });
        });
    </script>

    <!-- Chuông & Thông báo thời gian thực (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

</body>

</html>
