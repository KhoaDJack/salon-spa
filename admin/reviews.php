<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$message = '';
$message_type = 'success';

// =========================================================================
// XỬ LÝ CÁC THAO TÁC KIỂM DUYỆT ĐÁNH GIÁ (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. CHUYỂN TRẠNG THÁI HIỂN THỊ <-> ẨN (TOGGLE STATUS)
    if ($action === 'toggle_status') {
        $review_id = (int)($_POST['id'] ?? 0);
        if ($review_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE reviews SET status = IF(status = 'approved', 'hidden', 'approved') WHERE id = :id");
                $stmt->execute([':id' => $review_id]);
                $message = "Đã thay đổi trạng thái kiểm duyệt đánh giá #$review_id!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi đổi trạng thái: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 2. CẬP NHẬT TRẠNG THÁI KIỂM DUYỆT RÕ RÀNG (APPROVED, HIDDEN, PENDING)
    elseif ($action === 'update_status') {
        $review_id  = (int)($_POST['id'] ?? 0);
        $new_status = trim($_POST['status'] ?? 'approved');
        if ($review_id > 0 && in_array($new_status, ['approved', 'hidden', 'pending'], true)) {
            try {
                $stmt = $pdo->prepare("UPDATE reviews SET status = :status WHERE id = :id");
                $stmt->execute([':status' => $new_status, ':id' => $review_id]);
                $message = "Đã cập nhật trạng thái đánh giá #$review_id sang [" . strtoupper($new_status) . "]!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi cập nhật: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }

    // 3. XÓA ĐÁNH GIÁ SPAM / VI PHẠM
    elseif ($action === 'delete') {
        $review_id = (int)($_POST['id'] ?? 0);
        if ($review_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM reviews WHERE id = :id");
                $stmt->execute([':id' => $review_id]);
                $message = "Đã xóa vĩnh viễn đánh giá #$review_id khỏi hệ thống!";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $message = "Lỗi khi xóa đánh giá: " . $e->getMessage();
                $message_type = 'danger';
            }
        }
    }
}

// =========================================================================
// THỐNG KÊ KPI ĐÁNH GIÁ TOÀN HỆ THỐNG
// =========================================================================
try {
    $stat_total_reviews = (int)$pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
    $stat_avg_rating    = (float)$pdo->query("SELECT COALESCE(ROUND(AVG(rating), 1), 0.0) FROM reviews WHERE status = 'approved'")->fetchColumn();
    $stat_five_star     = (int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE rating = 5")->fetchColumn();
    $stat_hidden_count  = (int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE status = 'hidden'")->fetchColumn();
} catch (PDOException $e) {
    $stat_total_reviews = $stat_five_star = $stat_hidden_count = 0;
    $stat_avg_rating = 0.0;
}

// Lấy danh sách thợ cho dropdown lọc
$all_staff = [];
try {
    $all_staff = $pdo->query("SELECT id, full_name, position FROM staff ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// =========================================================================
// QUY CHUẨN .SKILL: TÌM KIẾM, LỌC, SẮP XẾP & PHÂN TRANG CHO ĐÁNH GIÁ
// =========================================================================
$search_q       = trim($_GET['q'] ?? '');
$raw_rating     = trim($_GET['rating'] ?? 'all');
$filter_rating  = in_array($raw_rating, ['1', '2', '3', '4', '5'], true) ? $raw_rating : 'all';
$filter_staff   = (int)($_GET['staff_id'] ?? 0);
$raw_status     = trim($_GET['status'] ?? 'all');
$filter_status  = in_array($raw_status, ['approved', 'hidden', 'pending'], true) ? $raw_status : 'all';
$raw_sort       = trim($_GET['sort'] ?? 'date_desc');
$sort_by        = in_array($raw_sort, ['date_desc', 'date_asc', 'rating_desc', 'rating_asc'], true) ? $raw_sort : 'date_desc';
$raw_limit      = trim($_GET['limit'] ?? '10');
$per_page_param = in_array($raw_limit, ['10', '20', '50', 'all'], true) ? $raw_limit : '10';
$page           = max(1, (int)($_GET['page'] ?? 1));

// Xây dựng điều kiện WHERE
$where_clauses = ["1=1"];
$params = [];

if (!empty($search_q)) {
    $where_clauses[] = "(r.customer_name LIKE :q OR r.customer_phone LIKE :q OR r.comment LIKE :q OR st.full_name LIKE :q)";
    $params[':q'] = "%$search_q%";
}
if ($filter_rating !== 'all' && is_numeric($filter_rating)) {
    $where_clauses[] = "r.rating = :frating";
    $params[':frating'] = (int)$filter_rating;
}
if ($filter_staff > 0) {
    $where_clauses[] = "r.staff_id = :fstaff";
    $params[':fstaff'] = $filter_staff;
}
if ($filter_status !== 'all' && in_array($filter_status, ['approved', 'hidden', 'pending'], true)) {
    $where_clauses[] = "r.status = :fstatus";
    $params[':fstatus'] = $filter_status;
}

$where_sql = implode(' AND ', $where_clauses);

// Sắp xếp
$order_sql = match ($sort_by) {
    'date_asc'    => 'ORDER BY r.created_at ASC, r.id ASC',
    'rating_desc' => 'ORDER BY r.rating DESC, r.created_at DESC',
    'rating_asc'  => 'ORDER BY r.rating ASC, r.created_at DESC',
    default       => 'ORDER BY r.created_at DESC, r.id DESC'
};

// Đếm tổng số bản ghi
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM reviews r 
    LEFT JOIN staff st ON r.staff_id = st.id 
    WHERE $where_sql
");
$count_stmt->execute($params);
$total_records = (int)$count_stmt->fetchColumn();

// Phân trang
if ($per_page_param === 'all') {
    $limit = $total_records > 0 ? $total_records : 1000;
    $offset = 0;
    $total_pages = 1;
} else {
    $limit = in_array((int)$per_page_param, [10, 20, 50], true) ? (int)$per_page_param : 10;
    $total_pages = max(1, (int)ceil($total_records / $limit));
    if ($page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $limit;
}

$reviews_query_params = [
    'q'        => $search_q,
    'rating'   => $filter_rating,
    'staff_id' => $filter_staff,
    'status'   => $filter_status,
    'sort'     => $sort_by,
    'limit'    => $per_page_param,
];
$reviews_action_url = 'reviews.php?' . htmlspecialchars(http_build_query(array_merge($reviews_query_params, ['page' => $page])), ENT_QUOTES, 'UTF-8');

// Truy vấn danh sách đánh giá
$reviews = [];
try {
    $rev_stmt = $pdo->prepare("
        SELECT r.*, st.full_name AS staff_name, st.position AS staff_position,
               a.appointment_date, a.appointment_time,
               COALESCE((SELECT GROUP_CONCAT(srv.name SEPARATOR ', ')
                         FROM appointment_services aps 
                         JOIN services srv ON aps.service_id = srv.id 
                         WHERE aps.appointment_id = a.id), s.name, 'Dịch vụ') AS service_names
        FROM reviews r
        LEFT JOIN staff st ON r.staff_id = st.id
        LEFT JOIN appointments a ON r.appointment_id = a.id
        LEFT JOIN services s ON a.service_id = s.id
        WHERE $where_sql
        $order_sql
        LIMIT $limit OFFSET $offset
    ");
    $rev_stmt->execute($params);
    $reviews = $rev_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $reviews = [];
}

// Hàm lấy chữ cái đầu
function getInitials($fullName) {
    $words = preg_split('/\s+/u', trim($fullName));
    if (count($words) >= 2) {
        $first = getFirstChar($words[0]);
        $last  = getFirstChar(end($words));
        return $first . $last;
    }
    return 'NV';
}
function getFirstChar($str) {
    if (function_exists('mb_substr')) return mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8');
    if (preg_match('/^./u', $str, $match)) return strtoupper($match[0]);
    return strtoupper(substr($str, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Đánh giá & Phản hồi - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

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
        .staff-avatar-sm {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d6efd, #0dcaf0);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
            flex-shrink: 0;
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
                <a class="nav-link text-white fw-semibold active" href="reviews.php">
                    <i class="bi bi-star-fill me-1 text-warning"></i> Đánh giá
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
            <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- HEADER TIÊU ĐỀ -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">Quản lý & Kiểm duyệt Đánh giá</h3>
                <p class="text-muted mb-0">Theo dõi cảm nhận khách hàng, điểm sao từng chuyên viên và kiểm duyệt ẩn các bình luận vi phạm</p>
            </div>
        </div>

        <!-- 4 THẺ THỐNG KÊ (STAT CARDS) -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-warning border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">ĐIỂM ĐÁNH GIÁ TRUNG BÌNH</p>
                            <h3 class="fw-bold mb-0 text-warning">
                                <?= $stat_avg_rating ?> <span class="fs-6 text-muted">/ 5.0</span>
                            </h3>
                            <small class="text-muted">Tính trên đánh giá công khai</small>
                        </div>
                        <div class="fs-1 text-warning"><i class="bi bi-star-half"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-primary border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">TỔNG LƯỢT ĐÁNH GIÁ</p>
                            <h3 class="fw-bold mb-0 text-dark"><?= $stat_total_reviews ?></h3>
                            <small class="text-muted">Từ các đơn hoàn thành</small>
                        </div>
                        <div class="fs-1 text-primary"><i class="bi bi-chat-heart-fill"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-success border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">ĐÁNH GIÁ 5 SAO (XUẤT SẮC)</p>
                            <h3 class="fw-bold mb-0 text-success"><?= $stat_five_star ?></h3>
                            <small class="text-muted">
                                Chiếm <?= $stat_total_reviews > 0 ? round(($stat_five_star / $stat_total_reviews) * 100, 1) : 0 ?>% tổng đánh giá
                            </small>
                        </div>
                        <div class="fs-1 text-success"><i class="bi bi-hand-thumbs-up-fill"></i></div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-secondary border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">ĐANG ẨN (VI PHẠM / SPAM)</p>
                            <h3 class="fw-bold mb-0 text-secondary"><?= $stat_hidden_count ?></h3>
                            <small class="text-muted">Không hiển thị công khai</small>
                        </div>
                        <div class="fs-1 text-secondary"><i class="bi bi-eye-slash-fill"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- THANH TÌM KIẾM, BỘ LỌC, SẮP XẾP VÀ PHÂN TRANG CHUẨN .SKILL -->
        <div class="card table-card bg-white mb-4">
            <div class="card-body p-3">
                <form method="GET" action="reviews.php" class="row g-2 align-items-center">

                    <!-- Tìm kiếm -->
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($search_q) ?>" placeholder="Tên khách, SĐT, thợ, nội dung...">
                        </div>
                    </div>

                    <!-- Lọc theo Số sao -->
                    <div class="col-md-2">
                        <select class="form-select" name="rating">
                            <option value="all" <?= $filter_rating === 'all' ? 'selected' : '' ?>>-- Mức điểm sao --</option>
                            <option value="5" <?= $filter_rating === '5' ? 'selected' : '' ?>>⭐⭐⭐⭐⭐ (5 sao)</option>
                            <option value="4" <?= $filter_rating === '4' ? 'selected' : '' ?>>⭐⭐⭐⭐ (4 sao)</option>
                            <option value="3" <?= $filter_rating === '3' ? 'selected' : '' ?>>⭐⭐⭐ (3 sao)</option>
                            <option value="2" <?= $filter_rating === '2' ? 'selected' : '' ?>>⭐⭐ (2 sao)</option>
                            <option value="1" <?= $filter_rating === '1' ? 'selected' : '' ?>>⭐ (1 sao)</option>
                        </select>
                    </div>

                    <!-- Lọc theo Chuyên viên -->
                    <div class="col-md-2">
                        <select class="form-select" name="staff_id">
                            <option value="0">-- Tất cả chuyên viên --</option>
                            <?php foreach ($all_staff as $st): ?>
                                <option value="<?= $st['id'] ?>" <?= $filter_staff === (int)$st['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($st['full_name']) ?> (<?= htmlspecialchars($st['position']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Lọc theo Trạng thái -->
                    <div class="col-md-2">
                        <select class="form-select" name="status">
                            <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>-- Trạng thái duyệt --</option>
                            <option value="approved" <?= $filter_status === 'approved' ? 'selected' : '' ?>>Hiển thị công khai (Approved)</option>
                            <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>Chờ duyệt (Pending)</option>
                            <option value="hidden" <?= $filter_status === 'hidden' ? 'selected' : '' ?>>Đang ẩn / Vi phạm (Hidden)</option>
                        </select>
                    </div>

                    <!-- Sắp xếp -->
                    <div class="col-md-1">
                        <select class="form-select" name="sort">
                            <option value="date_desc" <?= $sort_by === 'date_desc' ? 'selected' : '' ?>>Mới nhất</option>
                            <option value="date_asc" <?= $sort_by === 'date_asc' ? 'selected' : '' ?>>Cũ nhất</option>
                            <option value="rating_desc" <?= $sort_by === 'rating_desc' ? 'selected' : '' ?>>Sao cao ➔ thấp</option>
                            <option value="rating_asc" <?= $sort_by === 'rating_asc' ? 'selected' : '' ?>>Sao thấp ➔ cao</option>
                        </select>
                    </div>

                    <!-- Phân trang -->
                    <div class="col-md-1">
                        <select class="form-select" name="limit" title="Số lượng mỗi trang">
                            <option value="10" <?= $per_page_param === '10' ? 'selected' : '' ?>>10</option>
                            <option value="20" <?= $per_page_param === '20' ? 'selected' : '' ?>>20</option>
                            <option value="50" <?= $per_page_param === '50' ? 'selected' : '' ?>>50</option>
                            <option value="all" <?= $per_page_param === 'all' ? 'selected' : '' ?>>Tất cả</option>
                        </select>
                    </div>

                    <!-- Nút Lọc & Reset -->
                    <div class="col-md-1 d-flex gap-1">
                        <button type="submit" class="btn btn-primary w-100" title="Lọc"><i class="bi bi-funnel"></i></button>
                        <a href="reviews.php" class="btn btn-outline-secondary" title="Đặt lại bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                    </div>
                </form>
            </div>
        </div>

        <!-- BẢNG DANH SÁCH ĐÁNH GIÁ (F6.3) -->
        <div class="card table-card bg-white">
            <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-star me-2 text-warning"></i>Danh sách Đánh giá & Phản hồi (<?= $total_records ?> kết quả)
                </h5>
                <span class="badge bg-light text-dark border">
                    Điểm trung bình: <strong class="text-warning"><?= $stat_avg_rating ?> ⭐</strong>
                </span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4" style="width: 70px;">Mã</th>
                            <th>Khách hàng</th>
                            <th>Chuyên viên</th>
                            <th>Dịch vụ & Ngày làm</th>
                            <th style="width: 140px;">Điểm sao</th>
                            <th>Nhận xét của khách</th>
                            <th>Thời gian gửi</th>
                            <th>Trạng thái</th>
                            <th class="text-end pe-4" style="width: 160px;">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($reviews)): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-chat-square-heart display-5 d-block mb-3 text-secondary"></i>
                                    Chưa có đánh giá nào phù hợp với bộ lọc hiện tại.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($reviews as $rev): ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-muted">#<?= $rev['id'] ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($rev['customer_name']) ?></div>
                                        <a href="tel:<?= htmlspecialchars($rev['customer_phone']) ?>" class="small text-decoration-none text-muted">
                                            <i class="bi bi-telephone text-primary me-1"></i><?= htmlspecialchars($rev['customer_phone']) ?>
                                        </a>
                                        <div class="small text-muted">Đơn: #<?= $rev['appointment_id'] ?></div>
                                    </td>
                                    <td>
                                        <?php if (!empty($rev['staff_name'])): ?>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="staff-avatar-sm" style="width:32px; height:32px; font-size:11px;">
                                                    <?= getInitials($rev['staff_name']) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-semibold text-dark small"><?= htmlspecialchars($rev['staff_name']) ?></div>
                                                    <span class="badge bg-light text-muted border" style="font-size: 10px;">
                                                        <?= htmlspecialchars($rev['staff_position'] ?? 'Chuyên viên') ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">Không gán thợ</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark small"><?= htmlspecialchars($rev['service_names']) ?></div>
                                        <?php if (!empty($rev['appointment_date'])): ?>
                                            <small class="text-muted"><i class="bi bi-calendar-event me-1"></i><?= date('d/m/Y', strtotime($rev['appointment_date'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="text-warning fs-6">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                <i class="bi bi-star<?= $s <= (int)$rev['rating'] ? '-fill' : ' text-muted' ?>"></i>
                                            <?php endfor; ?>
                                        </div>
                                        <small class="fw-bold text-dark"><?= (int)$rev['rating'] ?> / 5 sao</small>
                                    </td>
                                    <td>
                                        <?php if (!empty($rev['comment'])): ?>
                                            <div class="p-2 bg-light rounded small text-dark border">
                                                <i class="bi bi-chat-quote-fill text-muted me-1"></i>
                                                "<?= htmlspecialchars($rev['comment']) ?>"
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">Khách chỉ chấm sao, không để lại lời bình</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?= date('d/m/Y', strtotime($rev['created_at'])) ?><br>
                                            <?= date('H:i', strtotime($rev['created_at'])) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php if ($rev['status'] === 'approved'): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="bi bi-check-circle me-1"></i>Hiển thị
                                            </span>
                                        <?php elseif ($rev['status'] === 'hidden'): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">
                                                <i class="bi bi-eye-slash me-1"></i>Đang ẩn
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                <i class="bi bi-hourglass me-1"></i>Chờ duyệt
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <!-- Đổi trạng thái kiểm duyệt (Approved / Pending / Hidden) -->
                                            <form method="POST" action="<?= $reviews_action_url ?>" class="d-inline">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="id" value="<?= $rev['id'] ?>">
                                                <select name="status" class="form-select form-select-sm" style="width: 130px; font-size: 12.5px;" onchange="this.form.submit()" title="Chọn trạng thái kiểm duyệt">
                                                    <option value="approved" <?= $rev['status'] === 'approved' ? 'selected' : '' ?>>✓ Hiển thị (Approved)</option>
                                                    <option value="pending" <?= $rev['status'] === 'pending' ? 'selected' : '' ?>>⏳ Chờ duyệt (Pending)</option>
                                                    <option value="hidden" <?= $rev['status'] === 'hidden' ? 'selected' : '' ?>>🚫 Đang ẩn (Hidden)</option>
                                                </select>
                                            </form>

                                            <!-- Nút Xóa review -->
                                            <form method="POST" action="<?= $reviews_action_url ?>" class="d-inline" onsubmit="return confirm('CẢNH BÁO: Xóa vĩnh viễn đánh giá này?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $rev['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Xóa đánh giá">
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
                        Hiển thị từ <strong><?= $offset + 1 ?></strong> đến <strong><?= min($offset + $limit, $total_records) ?></strong> trên tổng số <strong><?= $total_records ?></strong> đánh giá
                    </span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($reviews_query_params, ['page' => $page - 1])), ENT_QUOTES, 'UTF-8') ?>">&laquo; Trước</a>
                            </li>
                            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($reviews_query_params, ['page' => $p])), ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="?<?= htmlspecialchars(http_build_query(array_merge($reviews_query_params, ['page' => $page + 1])), ENT_QUOTES, 'UTF-8') ?>">Sau &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Chuông & Thông báo thời gian thực (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

</body>

</html>
