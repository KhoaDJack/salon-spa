<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php';

$cfg_salon_name   = get_salon_name($pdo);
$cfg_salon_slogan = get_setting($pdo, 'salon_slogan', 'Chăm sóc vẻ đẹp & Thư giãn tinh thần của bạn mỗi ngày.');

$error_message = '';
$staff_list = [];
$positions_list = [];
$staff_photo_files = [
    1 => 'Nhân Viên (1).png',
    2 => 'Nhân Viên (2).png',
    3 => 'Nhân Viên (3).png',
    4 => 'Nhân Viên (4).png',
    5 => 'Nhân Viên (5).png',
    6 => 'Nhân Viên (6).png',
];

$q = trim($_GET['q'] ?? '');
$current_position = trim($_GET['position'] ?? '');

try {
    // Lấy danh sách các vị trí
    $pos_stmt = $pdo->query("SELECT DISTINCT position FROM staff WHERE status = 1 AND position IS NOT NULL AND position != '' ORDER BY position ASC");
    $positions_list = $pos_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Xây dựng câu truy vấn có lọc & tìm kiếm
    $where = ["s.status = 1"];
    $params = [];

    if ($q !== '') {
        $where[] = "(s.full_name LIKE :q OR s.position LIKE :q)";
        $params[':q'] = "%$q%";
    }

    if ($current_position !== '') {
        $where[] = "s.position = :pos";
        $params[':pos'] = $current_position;
    }

    $where_sql = implode(' AND ', $where);
    $stmt = $pdo->prepare(
        "SELECT s.id, s.full_name, s.phone, s.email, s.position, s.experience,
                COALESCE(ROUND(AVG(r.rating), 1), 0.0) AS avg_rating,
                COUNT(r.id) AS review_count
         FROM staff s
         LEFT JOIN reviews r ON s.id = r.staff_id AND r.status = 'approved'
         WHERE $where_sql 
         GROUP BY s.id
         ORDER BY avg_rating DESC, review_count DESC, s.experience DESC, s.id ASC"
    );
    $stmt->execute($params);
    $staff_list = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $error_message = 'Không thể tải danh sách nhân viên lúc này. Vui lòng thử lại sau.';
}

// Hàm lấy 2 chữ cái đầu làm avatar an toàn không lỗi font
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
    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($str, 0, 1, 'UTF-8'), 'UTF-8');
    }
    if (preg_match('/^./u', $str, $match)) {
        return strtoupper($match[0]);
    }
    return strtoupper(substr($str, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đội ngũ Chuyên viên - <?= htmlspecialchars($cfg_salon_name) ?></title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS -->
    <link rel="stylesheet" href="../css/style.css">
    <style>
        .staff-avatar {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: linear-gradient(135deg, #BE8B44, #8E6124);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(158, 109, 43, 0.28);
        }
        .staff-avatar-image {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #E4C07A;
            box-shadow: 0 4px 12px rgba(58, 35, 23, 0.14);
        }
        .staff-card {
            border-radius: 16px;
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }
        .staff-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 24px rgba(58, 35, 23, 0.1) !important;
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->
    <?php
    $nav_prefix  = '../';
    $active_page = 'staff';
    require __DIR__ . '/../includes/navbar.php';
    ?>


    <!-- HEADER -->
    <section class="page-header py-5 bg-light text-center border-bottom">
        <div class="container">
            <p class="text-primary fw-bold mb-1 text-uppercase letter-spacing-1">ĐỘI NGŨ CHUYÊN GIA TẬN TÂM</p>
            <h1 class="fw-bold mb-2">Gặp Gỡ Đội Ngũ Nhân Viên Của Chúng Tôi</h1>
            <p class="text-muted mb-0">
                Những bàn tay tài hoa với nhiều năm kinh nghiệm, sẵn sàng mang đến cho bạn trải nghiệm tuyệt vời nhất.
            </p>
        </div>
    </section>


    <!-- BỘ LỌC VÀ TÌM KIẾM NHÂN VIÊN (F4.1) -->
    <section class="py-4 bg-white border-bottom">
        <div class="container">
            <div class="row align-items-center g-3">
                <!-- Vị trí / Chuyên môn Filter -->
                <div class="col-lg-7">
                    <div class="d-flex flex-wrap gap-2">
                        <a href="staff.php<?= !empty($q) ? '?q=' . urlencode($q) : '' ?>" class="btn btn-sm <?= empty($current_position) ? 'btn-primary' : 'btn-outline-secondary' ?>">
                            Tất cả chuyên môn
                        </a>
                        <?php foreach ($positions_list as $pos): ?>
                            <a href="staff.php?position=<?= urlencode($pos) ?><?= !empty($q) ? '&q=' . urlencode($q) : '' ?>" class="btn btn-sm <?= $current_position === $pos ? 'btn-primary' : 'btn-outline-secondary' ?>">
                                <?= htmlspecialchars($pos) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Tìm kiếm nhân viên -->
                <div class="col-lg-5">
                    <form method="GET" action="staff.php" class="d-flex gap-2">
                        <?php if (!empty($current_position)): ?>
                            <input type="hidden" name="position" value="<?= htmlspecialchars($current_position) ?>">
                        <?php endif; ?>
                        <div class="input-group">
                            <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Tìm tên nhân viên, chuyên môn...">
                            <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Tìm</button>
                        </div>
                        <?php if (!empty($q) || !empty($current_position)): ?>
                            <a href="staff.php" class="btn btn-outline-secondary" title="Đặt lại bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </section>


    <!-- STAFF LIST -->
    <section class="section-padding py-5">
        <div class="container">

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger text-center" role="alert">
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>

            <div class="row g-4">

                <?php if (empty($staff_list) && empty($error_message)): ?>
                    <div class="col-12 text-center py-5">
                        <div class="alert alert-warning d-inline-block px-4 py-3 border-0 shadow-sm">
                            <h5 class="alert-heading mb-2"><i class="bi bi-search me-2"></i>Không tìm thấy chuyên viên phù hợp!</h5>
                            <p class="mb-0 text-muted">
                                Vui lòng thử tìm kiếm với từ khóa khác hoặc xóa bộ lọc để hiển thị toàn bộ đội ngũ.
                            </p>
                        </div>
                    </div>
                <?php else: ?>

                    <?php foreach ($staff_list as $staff): ?>
                        <?php
                            $staff_photo = $staff_photo_files[(int)$staff['id']] ?? null;
                            $staff_photo_exists = $staff_photo !== null
                                && is_file(__DIR__ . '/../images/staff/' . $staff_photo);
                        ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="card staff-card border-0 shadow-sm h-100">
                                <div class="card-body text-center p-4 d-flex flex-column">

                                    <?php if ($staff_photo_exists): ?>
                                        <img src="../images/staff/<?= rawurlencode($staff_photo) ?>" alt="Ảnh <?= htmlspecialchars($staff['full_name'], ENT_QUOTES, 'UTF-8') ?>" class="staff-avatar-image mx-auto mb-3" loading="lazy">
                                    <?php else: ?>
                                        <div class="staff-avatar mx-auto mb-3">
                                            <?= htmlspecialchars(getInitials($staff['full_name'])) ?>
                                        </div>
                                    <?php endif; ?>

                                    <h4 class="fw-bold mb-1 text-dark">
                                        <?= htmlspecialchars($staff['full_name']) ?>
                                    </h4>

                                    <p class="text-primary fw-semibold mb-1">
                                        <i class="bi bi-stars me-1"></i><?= htmlspecialchars($staff['position'] ?? 'Chuyên viên') ?>
                                    </p>

                                    <!-- ĐIỂM SAO TRUNG BÌNH & ĐÁNH GIÁ (M6 - F6.2) -->
                                    <div class="mb-3">
                                        <?php if ((int)$staff['review_count'] > 0): ?>
                                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2 py-1">
                                                <i class="bi bi-star-fill text-warning me-1"></i><?= number_format((float)$staff['avg_rating'], 1) ?>
                                                <span class="text-muted small ms-1">(<?= (int)$staff['review_count'] ?> đánh giá)</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border px-2 py-1">
                                                <i class="bi bi-star text-secondary me-1"></i>0.0
                                                <span class="small ms-1">(Chưa có đánh giá)</span>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="text-muted small mb-3">
                                        <?php if (!empty($staff['phone'])): ?>
                                            <div><i class="bi bi-telephone text-primary me-1"></i><?= htmlspecialchars($staff['phone']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($staff['email'])): ?>
                                            <div><i class="bi bi-envelope text-primary me-1"></i><?= htmlspecialchars($staff['email']) ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <hr class="mt-auto mb-3 opacity-25">

                                    <div class="d-flex justify-content-between align-items-center mb-3 text-muted small px-2">
                                        <span><i class="bi bi-award text-warning me-1"></i> Kinh nghiệm:</span>
                                        <strong class="text-dark"><?= (int)($staff['experience'] ?? 1) ?> năm trong nghề</strong>
                                    </div>

                                    <!-- Nút đặt lịch chọn thẳng thợ này -->
                                    <a href="booking.php?staff_id=<?= (int)$staff['id'] ?>" class="btn btn-primary w-100 shadow-sm">
                                        <i class="bi bi-calendar-plus me-1"></i> Đặt lịch với thợ này
                                    </a>

                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>
    </section>


    <!-- FOOTER -->
    <?php require __DIR__ . '/../includes/footer.php'; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- JavaScript -->
    <script src="../js/main.js"></script>

</body>

</html>