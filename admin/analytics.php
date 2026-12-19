<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Chỉ tài khoản Admin hoặc Quản lý (Manager) mới được xem Thống kê & Doanh thu toàn hệ thống
check_admin_permission(['admin', 'manager']);

// =========================================================================
// 1. XỬ LÝ KHOẢNG THỜI GIAN LỌC (DATE RANGE)
// =========================================================================
$range     = trim($_GET['range'] ?? 'this_month');
$from_date = trim($_GET['from_date'] ?? '');
$to_date   = trim($_GET['to_date'] ?? '');
$active_tab = trim($_GET['tab'] ?? 'overview'); // 'overview', 'staff', 'appointments'

$today = date('Y-m-d');
$first_day_this_month = date('Y-m-01');
$last_day_this_month  = date('Y-m-t');

switch ($range) {
    case 'today':
        $from_date = $today;
        $to_date   = $today;
        break;
    case 'yesterday':
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $from_date = $yesterday;
        $to_date   = $yesterday;
        break;
    case 'this_week':
        $from_date = date('Y-m-d', strtotime('monday this week'));
        $to_date   = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'last_month':
        $from_date = date('Y-m-01', strtotime('first day of last month'));
        $to_date   = date('Y-m-t', strtotime('last day of last month'));
        break;
    case 'all':
        $from_date = '';
        $to_date   = '';
        break;
    case 'custom':
        // Sử dụng $from_date và $to_date từ form
        break;
    case 'this_month':
    default:
        $range     = 'this_month';
        $from_date = $first_day_this_month;
        $to_date   = $last_day_this_month;
        break;
}

// Xây dựng điều kiện lọc theo ngày cho câu query
$date_where = "1=1";
$date_params = [];
if (!empty($from_date) && !empty($to_date)) {
    $date_where = "a.appointment_date BETWEEN :fdate AND :tdate";
    $date_params[':fdate'] = $from_date;
    $date_params[':tdate'] = $to_date;
} elseif (!empty($from_date)) {
    $date_where = "a.appointment_date >= :fdate";
    $date_params[':fdate'] = $from_date;
} elseif (!empty($to_date)) {
    $date_where = "a.appointment_date <= :tdate";
    $date_params[':tdate'] = $to_date;
}

// =========================================================================
// BỘ LỌC CHI TIẾT ĐƠN HÀNG (DÙNG CHUNG CHO TAB 3 & XUẤT BÁO CÁO F7.5)
// =========================================================================
$search_q       = trim($_GET['q'] ?? '');
$filter_status  = trim($_GET['status'] ?? 'all');
$filter_staff   = (int)($_GET['staff_id'] ?? 0);
$filter_source  = trim($_GET['source'] ?? 'all');
$sort_by        = trim($_GET['sort'] ?? 'date_desc');
$per_page_param = trim($_GET['limit'] ?? '10');
$page           = max(1, (int)($_GET['page'] ?? 1));

$app_where  = [$date_where];
$app_params = $date_params;

if (!empty($search_q)) {
    $app_where[] = "(a.customer_name LIKE :sq OR a.customer_phone LIKE :sq OR a.id = :sqid)";
    $app_params[':sq'] = "%$search_q%";
    $app_params[':sqid'] = is_numeric($search_q) ? (int)$search_q : 0;
}
if ($filter_status !== 'all' && in_array($filter_status, ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'], true)) {
    $app_where[] = "a.status = :fstatus";
    $app_params[':fstatus'] = $filter_status;
} else {
    $filter_status = 'all';
}
if ($filter_staff === -1) {
    $app_where[] = "a.staff_id IS NULL";
} elseif ($filter_staff > 0) {
    $app_where[] = "a.staff_id = :fstaff";
    $app_params[':fstaff'] = $filter_staff;
}
if ($filter_source === 'walkin') {
    $app_where[] = "a.is_walkin = 1";
} elseif ($filter_source === 'web') {
    $app_where[] = "(a.is_walkin = 0 OR a.is_walkin IS NULL)";
} else {
    $filter_source = 'all';
}

$app_where_clause = implode(' AND ', $app_where);

$app_order_clause = match ($sort_by) {
    'date_asc'    => 'ORDER BY a.appointment_date ASC, a.appointment_time ASC',
    'price_desc'  => 'ORDER BY a.total_price DESC',
    'price_asc'   => 'ORDER BY a.total_price ASC',
    default       => 'ORDER BY a.appointment_date DESC, a.appointment_time DESC'
};

// Query string dùng chung cho các nút Xuất doanh thu (giữ trọn bộ lọc đang xem)
$revenue_export_params = array_filter([
    'range'     => $range,
    'from_date' => $from_date,
    'to_date'   => $to_date,
    'q'         => $search_q,
    'status'    => $filter_status !== 'all' ? $filter_status : '',
    'staff_id'  => $filter_staff !== 0 ? (string)$filter_staff : '',
    'source'    => $filter_source !== 'all' ? $filter_source : '',
    'sort'      => $sort_by !== 'date_desc' ? $sort_by : '',
], static fn($v) => $v !== '' && $v !== null);

function analytics_export_url(string $export_type, array $params): string {
    return 'analytics.php?' . htmlspecialchars(http_build_query(array_merge(['export' => $export_type], $params)), ENT_QUOTES, 'UTF-8');
}

function analytics_fetch_revenue_rows(PDO $pdo, string $where_clause, array $params, string $order_clause): array {
    $stmt = $pdo->prepare("
        SELECT a.id, a.customer_name, a.customer_phone, a.customer_email,
               COALESCE(GROUP_CONCAT(DISTINCT s2.name SEPARATOR ' + '), s1.name, 'Chưa xác định') AS service_names,
               COALESCE(st.full_name, 'Chưa gán thợ') AS staff_name,
               a.appointment_date, a.appointment_time,
               CASE WHEN a.is_walkin = 1 THEN 'Tại quầy (Walk-in)' ELSE 'Online (Web)' END AS source,
               a.total_price,
               CASE a.status
                    WHEN 'pending' THEN 'Chờ duyệt'
                    WHEN 'confirmed' THEN 'Đã duyệt'
                    WHEN 'in_progress' THEN 'Đang làm'
                    WHEN 'completed' THEN 'Hoàn thành'
                    WHEN 'cancelled' THEN 'Đã hủy'
                    ELSE a.status
               END AS status_vn,
               a.status,
               a.note
        FROM appointments a
        LEFT JOIN services s1 ON a.service_id = s1.id
        LEFT JOIN appointment_services asrv ON a.id = asrv.appointment_id
        LEFT JOIN services s2 ON asrv.service_id = s2.id
        LEFT JOIN staff st ON a.staff_id = st.id
        WHERE $where_clause
        GROUP BY a.id
        $order_clause
    ");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function analytics_fetch_staff_performance(PDO $pdo, string $date_where, array $date_params): array {
    $stmt = $pdo->prepare("
        SELECT s.id, s.full_name, s.position, s.experience,
               COUNT(a.id) AS total_assigned,
               SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
               SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
               COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS total_revenue,
               0 AS is_unassigned
        FROM staff s
        LEFT JOIN appointments a ON s.id = a.staff_id AND ($date_where)
        GROUP BY s.id
        ORDER BY total_revenue DESC, completed_count DESC
    ");
    $stmt->execute($date_params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Gộp các đơn chưa gán thợ (staff_id IS NULL) để khớp doanh thu KPI tổng
    $un_stmt = $pdo->prepare("
        SELECT COUNT(a.id) AS total_assigned,
               SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
               SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
               COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS total_revenue
        FROM appointments a
        WHERE a.staff_id IS NULL AND ($date_where)
    ");
    $un_stmt->execute($date_params);
    $un = $un_stmt->fetch(PDO::FETCH_ASSOC);
    if ($un && (int)$un['total_assigned'] > 0) {
        $rows[] = [
            'id'              => 0,
            'full_name'       => 'Chưa gán chuyên viên',
            'position'        => 'Đơn chờ điều phối',
            'experience'      => null,
            'total_assigned'  => (int)$un['total_assigned'],
            'completed_count' => (int)$un['completed_count'],
            'cancelled_count' => (int)$un['cancelled_count'],
            'total_revenue'   => (float)$un['total_revenue'],
            'is_unassigned'   => 1,
        ];
    }

    return $rows;
}

// =========================================================================
// 2. XUẤT DỮ LIỆU EXCEL (.XLS) VÀ CSV (.CSV) (F7.5)
// =========================================================================
if (isset($_GET['export'])) {
    // Khóa chặt phân quyền trước khi xuất bất kỳ file Excel/CSV nào
    check_admin_permission(['admin', 'manager']);
    $export_type = $_GET['export'];

    // Vô hiệu hóa hiển thị lỗi PHP trên luồng xuất để tránh chèn HTML warning làm hỏng bảng tính
    error_reporting(0);
    ini_set('display_errors', '0');
    if (ob_get_level()) {
        ob_end_clean();
    }

    // ---------------------------------------------------------------------
    // 2.1 XUẤT EXCEL (.XLS) DOANH THU & ĐƠN HÀNG - ĐỊNH DẠNG BẢNG CHUYÊN NGHIỆP
    // ---------------------------------------------------------------------
    if ($export_type === 'revenue_excel') {
        $filename = "Bao_cao_Doanh_thu_" . date('Ymd_His') . ".xls";
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $rows = analytics_fetch_revenue_rows($pdo, $app_where_clause, $app_params, $app_order_clause);

        $total_revenue_completed = 0;
        foreach ($rows as $r) {
            if ($r['status'] === 'completed') {
                $total_revenue_completed += (float)$r['total_price'];
            }
        }
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<!--[if gte mso 9]>
<xml>
<x:ExcelWorkbook>
<x:ExcelWorksheets>
<x:ExcelWorksheet>
<x:Name>Báo Cáo Doanh Thu</x:Name>
<x:WorksheetOptions>
<x:DisplayGridlines/>
</x:WorksheetOptions>
</x:ExcelWorksheet>
</x:ExcelWorksheets>
</x:ExcelWorkbook>
</xml>
<![endif]-->
<style>
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 13px; }
    table { border-collapse: collapse; width: 100%; margin-top: 10px; }
    th { background-color: #0d6efd; color: #ffffff; font-weight: bold; border: 1px solid #777777; padding: 10px 8px; text-align: left; vertical-align: middle; }
    td { border: 1px solid #cccccc; padding: 8px; vertical-align: middle; }
    .header-title { font-size: 18px; font-weight: bold; color: #0d6efd; }
    .header-info { font-size: 13px; color: #555555; margin-bottom: 12px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .num-format { mso-number-format: '#,##0'; text-align: right; }
    .phone-format { mso-number-format: '\@'; text-align: center; }
    .bg-summary { background-color: #e8f4fd; font-weight: bold; }
    .st-completed { color: #198754; font-weight: bold; }
    .st-cancelled { color: #dc3545; }
    .st-pending { color: #ffc107; font-weight: bold; }
    .st-in_progress { color: #0dcaf0; font-weight: bold; }
    .st-confirmed { color: #0d6efd; }
</style>
</head>
<body>
    <div class="header-title">BÁO CÁO DOANH THU &amp; DANH SÁCH LỊCH HẸN</div>
    <div class="header-info">
        Hệ thống Quản lý <?= htmlspecialchars($cfg_salon_name) ?> | Thời gian xuất: <strong><?= date('d/m/Y H:i:s') ?></strong> | 
        Kỳ báo cáo: <strong><?= !empty($from_date) ? date('d/m/Y', strtotime($from_date)) : 'Toàn bộ' ?></strong> đến <strong><?= !empty($to_date) ? date('d/m/Y', strtotime($to_date)) : 'Hiện tại' ?></strong>
    </div>
    <table border="1">
        <thead>
            <tr>
                <th style="width: 70px;" class="text-center">Mã đơn</th>
                <th style="width: 160px;">Khách hàng</th>
                <th style="width: 120px;" class="text-center">Số điện thoại</th>
                <th style="width: 180px;">Email</th>
                <th style="width: 220px;">Dịch vụ sử dụng</th>
                <th style="width: 150px;">Chuyên viên</th>
                <th style="width: 100px;" class="text-center">Ngày hẹn</th>
                <th style="width: 80px;" class="text-center">Giờ hẹn</th>
                <th style="width: 140px;">Nguồn đơn</th>
                <th style="width: 150px;" class="text-right">Tổng tiền (VNĐ)</th>
                <th style="width: 120px;" class="text-center">Trạng thái</th>
                <th style="width: 200px;">Ghi chú</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="12" class="text-center" style="padding: 20px;">Không có dữ liệu lịch hẹn nào trong khoảng thời gian này.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-center">#<?= $r['id'] ?></td>
                        <td><strong><?= htmlspecialchars($r['customer_name']) ?></strong></td>
                        <td class="phone-format"><?= htmlspecialchars($r['customer_phone']) ?></td>
                        <td><?= htmlspecialchars($r['customer_email'] ?? '') ?></td>
                        <td><?= htmlspecialchars($r['service_names']) ?></td>
                        <td><?= htmlspecialchars($r['staff_name']) ?></td>
                        <td class="text-center"><?= date('d/m/Y', strtotime($r['appointment_date'])) ?></td>
                        <td class="text-center"><?= substr($r['appointment_time'], 0, 5) ?></td>
                        <td><?= htmlspecialchars($r['source']) ?></td>
                        <td class="num-format"><?= (float)$r['total_price'] ?></td>
                        <td class="text-center <?= 'st-' . $r['status'] ?>"><?= htmlspecialchars($r['status_vn']) ?></td>
                        <td><?= htmlspecialchars($r['note'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="bg-summary">
                    <td colspan="9" class="text-right" style="padding: 10px;"><strong>TỔNG DOANH THU THỰC THU (CÁC ĐƠN ĐÃ HOÀN THÀNH):</strong></td>
                    <td class="num-format" style="font-size: 14px; color: #198754; padding: 10px;"><strong><?= $total_revenue_completed ?></strong></td>
                    <td colspan="2" style="font-weight: bold;">VNĐ</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
<?php
        exit;
    }

    // ---------------------------------------------------------------------
    // 2.2 XUẤT EXCEL (.XLS) HIỆU SUẤT NHÂN VIÊN - ĐỊNH DẠNG BẢNG CHUYÊN NGHIỆP
    // ---------------------------------------------------------------------
    elseif ($export_type === 'staff_excel') {
        $filename = "Hieu_suat_Nhan_vien_" . date('Ymd_His') . ".xls";
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $staff_rows = analytics_fetch_staff_performance($pdo, $date_where, $date_params);

        $sum_staff_revenue = 0;
        $sum_staff_completed = 0;
        foreach ($staff_rows as $sr) {
            $sum_staff_revenue += (float)$sr['total_revenue'];
            $sum_staff_completed += (int)$sr['completed_count'];
        }
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<!--[if gte mso 9]>
<xml>
<x:ExcelWorkbook>
<x:ExcelWorksheets>
<x:ExcelWorksheet>
<x:Name>Hiệu Suất Nhân Viên</x:Name>
<x:WorksheetOptions>
<x:DisplayGridlines/>
</x:WorksheetOptions>
</x:ExcelWorksheet>
</x:ExcelWorksheets>
</x:ExcelWorkbook>
</xml>
<![endif]-->
<style>
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 13px; }
    table { border-collapse: collapse; width: 100%; margin-top: 10px; }
    th { background-color: #198754; color: #ffffff; font-weight: bold; border: 1px solid #777777; padding: 10px 8px; text-align: left; }
    td { border: 1px solid #cccccc; padding: 8px; vertical-align: middle; }
    .header-title { font-size: 18px; font-weight: bold; color: #198754; }
    .header-info { font-size: 13px; color: #555555; margin-bottom: 12px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .num-format { mso-number-format: '#,##0'; text-align: right; }
    .bg-summary { background-color: #eaf7ed; font-weight: bold; }
</style>
</head>
<body>
    <div class="header-title">BÁO CÁO HIỆU SUẤT &amp; NĂNG SUẤT CHUYÊN VIÊN</div>
    <div class="header-info">
        Hệ thống Quản lý <?= htmlspecialchars($cfg_salon_name) ?> | Thời gian xuất: <strong><?= date('d/m/Y H:i:s') ?></strong> |
        Kỳ báo cáo: <strong><?= !empty($from_date) ? date('d/m/Y', strtotime($from_date)) : 'Toàn bộ' ?></strong> đến <strong><?= !empty($to_date) ? date('d/m/Y', strtotime($to_date)) : 'Hiện tại' ?></strong>
    </div>
    <table border="1">
        <thead>
            <tr>
                <th style="width: 70px;" class="text-center">Thứ hạng</th>
                <th style="width: 90px;" class="text-center">Mã NV</th>
                <th style="width: 180px;">Họ và tên</th>
                <th style="width: 160px;">Chức vụ / Vị trí</th>
                <th style="width: 100px;" class="text-center">Kinh nghiệm</th>
                <th style="width: 130px;" class="text-center">Tổng ca tiếp nhận</th>
                <th style="width: 130px;" class="text-center">Ca hoàn thành</th>
                <th style="width: 120px;" class="text-center">Tỷ lệ xong (%)</th>
                <th style="width: 180px;" class="text-right">Doanh thu tạo ra (VNĐ)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($staff_rows as $idx => $st): ?>
                <?php
                $is_unassigned = !empty($st['is_unassigned']);
                $total = (int)$st['total_assigned'];
                $comp  = (int)$st['completed_count'];
                $rate  = $total > 0 ? round(($comp / $total) * 100, 1) : 0;
                ?>
                <tr>
                    <td class="text-center fw-bold"><?= $is_unassigned ? '-' : '#' . ($idx + 1) ?></td>
                    <td class="text-center"><?= $is_unassigned ? 'CHƯA GÁN' : 'NV-' . str_pad($st['id'], 3, '0', STR_PAD_LEFT) ?></td>
                    <td><strong><?= htmlspecialchars($st['full_name']) ?></strong></td>
                    <td><?= htmlspecialchars($st['position']) ?></td>
                    <td class="text-center"><?= $is_unassigned ? '-' : (int)$st['experience'] . ' năm' ?></td>
                    <td class="text-center"><?= $total ?></td>
                    <td class="text-center" style="font-weight: bold; color: #198754;"><?= $comp ?></td>
                    <td class="text-center"><?= $rate ?>%</td>
                    <td class="num-format" style="font-weight: bold; color: #198754;"><?= (float)$st['total_revenue'] ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="bg-summary">
                <td colspan="6" class="text-right" style="padding: 10px;"><strong>TỔNG CỘNG:</strong></td>
                <td class="text-center" style="font-weight: bold; font-size: 14px;"><?= $sum_staff_completed ?> ca</td>
                <td class="text-center">-</td>
                <td class="num-format" style="font-weight: bold; font-size: 14px; color: #198754;"><?= $sum_staff_revenue ?></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
<?php
        exit;
    }

    // ---------------------------------------------------------------------
    // 2.3 XUẤT CSV (.CSV) DOANH THU & ĐƠN HÀNG (ĐÃ FIX $escape TRÊN PHP 8.4+)
    // ---------------------------------------------------------------------
    elseif ($export_type === 'revenue_csv') {
        $filename = "Bao_cao_Doanh_thu_" . date('Ymd_His') . ".csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        // Thêm UTF-8 BOM
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'Mã đơn', 'Khách hàng', 'Số điện thoại', 'Email', 'Dịch vụ', 
            'Chuyên viên', 'Ngày hẹn', 'Giờ hẹn', 'Nguồn đơn', 'Tổng thanh toán (VNĐ)', 'Trạng thái', 'Ghi chú'
        ], ',', '"', '\\');

        $csv_rows = analytics_fetch_revenue_rows($pdo, $app_where_clause, $app_params, $app_order_clause);

        foreach ($csv_rows as $row) {
            fputcsv($output, [
                '#' . $row['id'],
                $row['customer_name'],
                $row['customer_phone'],
                $row['customer_email'] ?? '',
                $row['service_names'],
                $row['staff_name'],
                date('d/m/Y', strtotime($row['appointment_date'])),
                substr($row['appointment_time'], 0, 5),
                $row['source'],
                number_format((float)$row['total_price'], 0, '', ''),
                $row['status_vn'],
                $row['note'] ?? ''
            ], ',', '"', '\\');
        }
        fclose($output);
        exit;
    }

    // ---------------------------------------------------------------------
    // 2.4 XUẤT CSV (.CSV) HIỆU SUẤT NHÂN VIÊN (ĐÃ FIX $escape TRÊN PHP 8.4+)
    // ---------------------------------------------------------------------
    elseif ($export_type === 'staff_csv') {
        $filename = "Hieu_suat_Nhan_vien_" . date('Ymd_His') . ".csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'Mã NV', 'Họ và tên', 'Chức vụ', 'Tổng ca tiếp nhận', 'Ca hoàn thành', 
            'Tỷ lệ hoàn thành (%)', 'Tổng doanh thu tạo ra (VNĐ)'
        ], ',', '"', '\\');

        $staff_csv_rows = analytics_fetch_staff_performance($pdo, $date_where, $date_params);

        foreach ($staff_csv_rows as $st) {
            $is_unassigned = !empty($st['is_unassigned']);
            $total = (int)$st['total_assigned'];
            $comp = (int)$st['completed_count'];
            $rate = $total > 0 ? round(($comp / $total) * 100, 1) : 0;
            fputcsv($output, [
                $is_unassigned ? 'CHƯA GÁN' : 'NV-' . str_pad($st['id'], 3, '0', STR_PAD_LEFT),
                $st['full_name'],
                $st['position'],
                $total,
                $comp,
                $rate . '%',
                number_format((float)$st['total_revenue'], 0, '', '')
            ], ',', '"', '\\');
        }
        fclose($output);
        exit;
    }
}

// =========================================================================
// 3. TÍNH TOÁN CÁC CHỈ SỐ KPI TỔNG QUAN (F7.1)
// =========================================================================
try {
    // 3.1 Tổng quan KPI theo khoảng thời gian đã lọc
    $kpi_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_appointments,
            SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN a.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_count,
            SUM(CASE WHEN a.status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
            SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            SUM(CASE WHEN a.is_walkin = 1 THEN 1 ELSE 0 END) AS walkin_count,
            SUM(CASE WHEN a.is_walkin = 0 OR a.is_walkin IS NULL THEN 1 ELSE 0 END) AS web_count,
            COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS total_revenue,
            COALESCE(SUM(CASE WHEN a.status IN ('confirmed', 'in_progress') THEN a.total_price ELSE 0 END), 0) AS estimated_revenue
        FROM appointments a
        WHERE $date_where
    ");
    $kpi_stmt->execute($date_params);
    $kpi = $kpi_stmt->fetch(PDO::FETCH_ASSOC);

    $total_app      = (int)($kpi['total_appointments'] ?? 0);
    $completed_app  = (int)($kpi['completed_count'] ?? 0);
    $in_progress_app= (int)($kpi['in_progress_count'] ?? 0);
    $confirmed_app  = (int)($kpi['confirmed_count'] ?? 0);
    $pending_app    = (int)($kpi['pending_count'] ?? 0);
    $cancelled_app  = (int)($kpi['cancelled_count'] ?? 0);
    $walkin_app     = (int)($kpi['walkin_count'] ?? 0);
    $web_app        = (int)($kpi['web_count'] ?? 0);
    $actual_revenue = (float)($kpi['total_revenue'] ?? 0);
    $est_revenue    = (float)($kpi['estimated_revenue'] ?? 0);

    // Tỷ lệ hoàn thành
    $completion_rate = $total_app > 0 ? round(($completed_app / $total_app) * 100, 1) : 0;

    // 3.2 Dữ liệu biểu đồ doanh thu theo từng ngày (Timeline Chart - F7.2)
    $daily_stmt = $pdo->prepare("
        SELECT 
            a.appointment_date,
            COUNT(*) AS count_total,
            SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) AS count_completed,
            COALESCE(SUM(CASE WHEN a.status = 'completed' THEN a.total_price ELSE 0 END), 0) AS revenue
        FROM appointments a
        WHERE $date_where
        GROUP BY a.appointment_date
        ORDER BY a.appointment_date ASC
    ");
    $daily_stmt->execute($date_params);
    $daily_data = $daily_stmt->fetchAll(PDO::FETCH_ASSOC);

    $chart_dates = [];
    $chart_revenues = [];
    $chart_completed = [];
    foreach ($daily_data as $row) {
        $chart_dates[] = date('d/m', strtotime($row['appointment_date']));
        $chart_revenues[] = (float)$row['revenue'];
        $chart_completed[] = (int)$row['count_completed'];
    }

    // 3.3 Top 5 Dịch vụ được ưa chuộng nhất (F7.2)
    $top_srv_stmt = $pdo->prepare("
        SELECT s.name AS service_name, COUNT(sub.service_id) AS booking_count, COALESCE(SUM(sub.price), 0) AS total_srv_revenue
        FROM (
            SELECT a.id, COALESCE(asrv.service_id, a.service_id) AS service_id, COALESCE(asrv.price, a.total_price) AS price
            FROM appointments a
            LEFT JOIN appointment_services asrv ON a.id = asrv.appointment_id
            WHERE $date_where AND a.status = 'completed'
        ) sub
        JOIN services s ON sub.service_id = s.id
        GROUP BY sub.service_id
        ORDER BY booking_count DESC, total_srv_revenue DESC
        LIMIT 5
    ");
    $top_srv_stmt->execute($date_params);
    $top_services = $top_srv_stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3.4 Báo cáo hiệu suất từng nhân viên (F7.3, F7.4)
    $staff_performance = analytics_fetch_staff_performance($pdo, $date_where, $date_params);

} catch (PDOException $e) {
    error_log($e->getMessage());
    $total_app = $completed_app = $actual_revenue = $est_revenue = $completion_rate = 0;
    $chart_dates = $chart_revenues = $chart_completed = [];
    $top_services = [];
    $staff_performance = [];
}

// =========================================================================
// 4. LẤY DANH SÁCH ĐƠN HÀNG CHI TIẾT THEO BỘ LỌC CHUẨN .SKILL (TAB 3)
// =========================================================================
// Đếm tổng số đơn (các điều kiện $app_where_clause, $app_params, $app_order_clause đã chuẩn bị phía trên)
$c_stmt = $pdo->prepare("SELECT COUNT(DISTINCT a.id) FROM appointments a WHERE $app_where_clause");
$c_stmt->execute($app_params);
$total_detail_records = (int)$c_stmt->fetchColumn();

// Phân trang
if ($per_page_param === 'all') {
    $limit = $total_detail_records > 0 ? $total_detail_records : 1000;
    $offset = 0;
    $total_pages = 1;
} else {
    $limit = in_array((int)$per_page_param, [10, 20, 50], true) ? (int)$per_page_param : 10;
    $total_pages = max(1, (int)ceil($total_detail_records / $limit));
    if ($page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $limit;
}

// Lấy danh sách lịch hẹn
$detail_sql = "
    SELECT 
        a.id, a.customer_name, a.customer_phone, a.customer_email,
        a.appointment_date, a.appointment_time, a.status, a.note,
        a.is_walkin, a.total_price, a.total_duration,
        st.full_name AS staff_name,
        COALESCE(GROUP_CONCAT(DISTINCT s2.name SEPARATOR ', '), s1.name, 'Chưa xác định') AS all_services_names
    FROM appointments a
    LEFT JOIN services s1 ON a.service_id = s1.id
    LEFT JOIN appointment_services asrv ON a.id = asrv.appointment_id
    LEFT JOIN services s2 ON asrv.service_id = s2.id
    LEFT JOIN staff st ON a.staff_id = st.id
    WHERE $app_where_clause
    GROUP BY a.id
    $app_order_clause
    LIMIT $limit OFFSET $offset
";
$det_stmt = $pdo->prepare($detail_sql);
$det_stmt->execute($app_params);
$detailed_appointments = $det_stmt->fetchAll(PDO::FETCH_ASSOC);

// Lấy danh sách nhân viên phục vụ dropdown
$all_staff_list = [];
try {
    $all_staff_list = $pdo->query("SELECT id, full_name, position FROM staff ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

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
    <title>Báo cáo & Thống kê - <?= htmlspecialchars($cfg_salon_name) ?> Admin</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/admin-layout.css">

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d6efd, #0dcaf0);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12px;
            flex-shrink: 0;
        }
        .nav-tabs .nav-link {
            font-size: 1.05rem;
            font-weight: 600;
            color: #6c757d;
            border: none;
            padding: 12px 24px;
            border-bottom: 3px solid transparent;
        }
        .nav-tabs .nav-link.active {
            color: #0d6efd;
            border-bottom: 3px solid #0d6efd;
            background: transparent;
        }
        .badge-pending { background-color: #ffc107; color: #212529; }
        .badge-confirmed { background-color: #0d6efd; color: #fff; }
        .badge-in_progress { background-color: #0dcaf0; color: #212529; }
        .badge-completed { background-color: #198754; color: #fff; }
        .badge-cancelled { background-color: #dc3545; color: #fff; }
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
                <a class="nav-link text-white-50" href="reviews.php">
                    <i class="bi bi-star me-1 text-warning"></i> Đánh giá
                </a>
                <a class="nav-link text-white fw-semibold active" href="analytics.php">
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

        <!-- HEADER TIÊU ĐỀ & THANH CHỌN KỲ BÁO CÁO -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-1">Thống kê Doanh thu & Báo cáo Hiệu suất</h3>
                <p class="text-muted mb-0">Theo dõi doanh thu thực thu, tỷ lệ hoàn tất ca, đánh giá năng suất chuyên viên và xuất báo cáo Excel</p>
            </div>

            <!-- Nút Export Nhanh (F7.5) -->
            <div class="d-flex flex-wrap gap-2 mt-2 mt-md-0">
                <div class="btn-group shadow-sm">
                    <a href="<?= analytics_export_url('revenue_excel', $revenue_export_params) ?>" class="btn btn-success">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i> Xuất Excel Doanh Thu (.xls)
                    </a>
                    <button type="button" class="btn btn-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="visually-hidden">Tùy chọn</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="<?= analytics_export_url('revenue_excel', $revenue_export_params) ?>">
                                <i class="bi bi-file-earmark-excel text-success me-2"></i>Excel có bảng kẻ & màu (.xls)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= analytics_export_url('revenue_csv', $revenue_export_params) ?>">
                                <i class="bi bi-filetype-csv text-primary me-2"></i>File dữ liệu (.csv)
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="btn-group shadow-sm">
                    <a href="analytics.php?export=staff_excel&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" class="btn btn-outline-success bg-white">
                        <i class="bi bi-people-fill me-1"></i> Xuất Excel Thợ (.xls)
                    </a>
                    <button type="button" class="btn btn-outline-success bg-white dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="visually-hidden">Tùy chọn</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="analytics.php?export=staff_excel&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>">
                                <i class="bi bi-file-earmark-excel text-success me-2"></i>Excel có bảng kẻ & màu (.xls)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="analytics.php?export=staff_csv&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>">
                                <i class="bi bi-filetype-csv text-primary me-2"></i>File dữ liệu (.csv)
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- THANH BỘ LỌC KHOẢNG THỜI GIAN (DATE RANGE FILTER) -->
        <div class="card table-card bg-white mb-4">
            <div class="card-body p-3">
                <form method="GET" action="analytics.php" class="row g-2 align-items-center">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($active_tab) ?>">

                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1 text-muted">Khoảng thời gian báo cáo:</label>
                        <select class="form-select" name="range" id="rangeSelect">
                            <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Hôm nay (<?= date('d/m') ?>)</option>
                            <option value="yesterday" <?= $range === 'yesterday' ? 'selected' : '' ?>>Hôm qua</option>
                            <option value="this_week" <?= $range === 'this_week' ? 'selected' : '' ?>>Tuần này</option>
                            <option value="this_month" <?= $range === 'this_month' ? 'selected' : '' ?>>Tháng này (Tháng <?= date('m/Y') ?>)</option>
                            <option value="last_month" <?= $range === 'last_month' ? 'selected' : '' ?>>Tháng trước</option>
                            <option value="all" <?= $range === 'all' ? 'selected' : '' ?>>Toàn bộ thời gian</option>
                            <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Tùy chỉnh khoảng ngày...</option>
                        </select>
                    </div>

                    <div class="col-md-3" id="fromDateCol" style="<?= $range === 'custom' ? '' : 'display:none;' ?>">
                        <label class="form-label small fw-bold mb-1 text-muted">Từ ngày:</label>
                        <input type="date" class="form-control" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                    </div>

                    <div class="col-md-3" id="toDateCol" style="<?= $range === 'custom' ? '' : 'display:none;' ?>">
                        <label class="form-label small fw-bold mb-1 text-muted">Đến ngày:</label>
                        <input type="date" class="form-control" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
                    </div>

                    <div class="col-md-3 mt-auto">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-funnel me-1"></i> Xem Báo Cáo
                            </button>
                            <a href="analytics.php?range=this_month" class="btn btn-outline-secondary" title="Đặt lại kỳ này">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- 4 THẺ CHỈ SỐ DOANH THU & NĂNG SUẤT (KPI CARDS - F7.1) -->
        <div class="row g-3 mb-4">
            <!-- 1. Doanh thu thực tế -->
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-success border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">DOANH THU THỰC THU</p>
                            <h4 class="fw-bold mb-0 text-success">
                                <?= number_format($actual_revenue, 0, ',', '.') ?> đ
                            </h4>
                            <small class="text-muted"><?= $completed_app ?> đơn đã thanh toán xong</small>
                        </div>
                        <div class="fs-1 text-success"><i class="bi bi-cash-stack"></i></div>
                    </div>
                </div>
            </div>

            <!-- 2. Doanh thu tạm tính -->
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-primary border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">DOANH THU DỰ KIẾN</p>
                            <h4 class="fw-bold mb-0 text-primary">
                                <?= number_format($est_revenue, 0, ',', '.') ?> đ
                            </h4>
                            <small class="text-muted"><?= $confirmed_app + $in_progress_app ?> đơn đang/chờ làm</small>
                        </div>
                        <div class="fs-1 text-primary"><i class="bi bi-hourglass-split"></i></div>
                    </div>
                </div>
            </div>

            <!-- 3. Tổng lượt đặt lịch & Tỷ lệ hoàn thành -->
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-info border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">TỔNG LỊCH TIẾP NHẬN</p>
                            <h4 class="fw-bold mb-0 text-dark"><?= $total_app ?></h4>
                            <small class="text-muted">Tỷ lệ xong: <strong class="text-success"><?= $completion_rate ?>%</strong></small>
                        </div>
                        <div class="fs-1 text-info"><i class="bi bi-calendar-check"></i></div>
                    </div>
                </div>
            </div>

            <!-- 4. Nguồn khách (Walk-in vs Web) -->
            <div class="col-md-3">
                <div class="card stat-card bg-white p-3 border-start border-warning border-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted small fw-bold mb-1">CƠ CẤU NGUỒN KHÁCH</p>
                            <h4 class="fw-bold mb-0 text-dark"><?= $web_app ?> / <?= $walkin_app ?></h4>
                            <small class="text-muted">Web: <strong><?= $web_app ?></strong> | Quầy: <strong><?= $walkin_app ?></strong></small>
                        </div>
                        <div class="fs-1 text-warning"><i class="bi bi-pie-chart-fill"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABS ĐIỀU HƯỚNG TRANG BÁO CÁO -->
        <ul class="nav nav-tabs mb-4 border-bottom">
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'overview' ? 'active' : '' ?>" href="analytics.php?tab=overview&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>">
                    <i class="bi bi-bar-chart-line-fill me-2"></i>Biểu Đồ & Xu Hướng Doanh Thu
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'staff' ? 'active' : '' ?>" href="analytics.php?tab=staff&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>">
                    <i class="bi bi-person-lines-fill me-2"></i>Báo Cáo Hiệu Suất Nhân Viên (<?= count($staff_performance) ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $active_tab === 'appointments' ? 'active' : '' ?>" href="analytics.php?tab=appointments&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>">
                    <i class="bi bi-receipt-cutoff me-2"></i>Chi Tiết Đơn Hàng & Doanh Thu (<?= $total_detail_records ?>)
                </a>
            </li>
        </ul>

        <?php if ($active_tab === 'overview'): ?>
            <!-- =============================================================
                 TAB 1: TỔNG QUAN & BIỂU ĐỒ (CHARTS - F7.1, F7.2)
            ============================================================== -->
            <div class="row g-4 mb-4">
                <!-- BIỂU ĐỒ CỘT DOANH THU THEO THỜI GIAN -->
                <div class="col-lg-8">
                    <div class="card table-card bg-white p-4 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0 text-dark">
                                <i class="bi bi-graph-up me-2 text-primary"></i>Biểu đồ Doanh thu & Ca hoàn tất theo ngày
                            </h5>
                            <span class="badge bg-light text-muted border">Đơn vị: VNĐ</span>
                        </div>
                        <div style="height: 320px;">
                            <canvas id="revenueTimelineChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- BIỂU ĐỒ TRÒN TRẠNG THÁI LỊCH HẸN -->
                <div class="col-lg-4">
                    <div class="card table-card bg-white p-4 h-100">
                        <h5 class="fw-bold mb-3 text-dark">
                            <i class="bi bi-pie-chart me-2 text-primary"></i>Tỷ lệ trạng thái lịch hẹn
                        </h5>
                        <div style="height: 250px;" class="d-flex justify-content-center">
                            <canvas id="statusDonutChart"></canvas>
                        </div>
                        <div class="mt-3 small text-muted text-center">
                            Tổng tiếp nhận: <strong><?= $total_app ?></strong> đơn trong kỳ
                        </div>
                    </div>
                </div>
            </div>

            <!-- HÀNG 2: TOP DỊCH VỤ DOANH THU CAO NHẤT -->
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="card table-card bg-white p-4 h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0 text-dark">
                                <i class="bi bi-trophy me-2 text-warning"></i>Top Dịch vụ Đem Lại Doanh Thu Cao Nhất
                            </h5>
                            <a href="services.php" class="small text-decoration-none">Quản lý Dịch vụ &raquo;</a>
                        </div>

                        <?php if (empty($top_services)): ?>
                            <div class="text-center py-4 text-muted">
                                Chưa có đơn hoàn thành nào trong khoảng thời gian này để thống kê.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Tên Dịch Vụ</th>
                                            <th class="text-center">Số Lượt Đặt</th>
                                            <th class="text-end">Doanh Thu Thu Được</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($top_services as $idx => $ts): ?>
                                            <tr>
                                                <td class="fw-bold text-muted"><?= $idx + 1 ?></td>
                                                <td>
                                                    <span class="fw-bold text-dark"><?= htmlspecialchars($ts['service_name']) ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                        <?= (int)$ts['booking_count'] ?> lượt
                                                    </span>
                                                </td>
                                                <td class="text-end fw-bold text-success">
                                                    <?= number_format((float)$ts['total_srv_revenue'], 0, ',', '.') ?> đ
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- BẢNG TỔNG KẾT TÀI CHÍNH NHANH -->
                <div class="col-lg-5">
                    <div class="card table-card bg-white p-4 h-100">
                        <h5 class="fw-bold mb-3 text-dark">
                            <i class="bi bi-wallet2 me-2 text-success"></i>Tổng kết Hoạt động Vận hành
                        </h5>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                <div>
                                    <span class="fw-semibold">Tổng doanh thu thực tế</span>
                                    <div class="small text-muted">Từ <?= $completed_app ?> đơn hoàn thành</div>
                                </div>
                                <span class="fw-bold text-success fs-5"><?= number_format($actual_revenue, 0, ',', '.') ?> đ</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                <div>
                                    <span class="fw-semibold">Doanh thu dự kiến</span>
                                    <div class="small text-muted">Từ đơn đã duyệt & đang làm</div>
                                </div>
                                <span class="fw-bold text-primary"><?= number_format($est_revenue, 0, ',', '.') ?> đ</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                <div>
                                    <span class="fw-semibold">Tỷ lệ hủy đơn</span>
                                    <div class="small text-muted"><?= $cancelled_app ?> ca hủy bỏ</div>
                                </div>
                                <span class="fw-bold text-danger"><?= $total_app > 0 ? round(($cancelled_app / $total_app) * 100, 1) : 0 ?>%</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                <div>
                                    <span class="fw-semibold">Giá trị trung bình / đơn (AOV)</span>
                                    <div class="small text-muted">Doanh thu / Ca hoàn thành</div>
                                </div>
                                <span class="fw-bold text-dark">
                                    <?= $completed_app > 0 ? number_format($actual_revenue / $completed_app, 0, ',', '.') : 0 ?> đ
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

        <?php elseif ($active_tab === 'staff'): ?>
            <!-- =============================================================
                 TAB 2: BÁO CÁO HIỆU SUẤT NHÂN VIÊN (F7.3, F7.4)
            ============================================================== -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="fw-bold mb-1 text-dark">
                            <i class="bi bi-people-fill me-2 text-primary"></i>Bảng So Sánh Năng Suất & Doanh Thu Chuyên Viên
                        </h5>
                        <p class="text-muted small mb-0">Thống kê ca phục vụ, tỷ lệ hoàn tất và doanh thu để làm căn cứ tính hoa hồng / thưởng tháng</p>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <a href="analytics.php?export=staff_excel&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" class="btn btn-outline-success">
                            <i class="bi bi-file-earmark-excel-fill me-1"></i> Xuất Excel Thợ (.xls)
                        </a>
                        <a href="analytics.php?export=staff_csv&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" class="btn btn-outline-secondary">
                            CSV
                        </a>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 70px;">Hạng</th>
                                <th>Chuyên viên</th>
                                <th>Chức vụ</th>
                                <th>Kinh nghiệm</th>
                                <th class="text-center">Tổng ca tiếp nhận</th>
                                <th class="text-center">Ca hoàn thành</th>
                                <th class="text-center">Tỷ lệ xong</th>
                                <th class="text-end pe-4">Doanh thu đem lại</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staff_performance)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        Chưa có dữ liệu nhân viên trong hệ thống.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($staff_performance as $rank => $st): ?>
                                    <?php 
                                    $is_unassigned = !empty($st['is_unassigned']);
                                    $st_total = (int)$st['total_assigned'];
                                    $st_comp  = (int)$st['completed_count'];
                                    $st_rate  = $st_total > 0 ? round(($st_comp / $st_total) * 100, 1) : 0;
                                    ?>
                                    <tr class="<?= $is_unassigned ? 'table-light' : '' ?>">
                                        <td class="ps-4 fw-bold">
                                            <?php if ($is_unassigned): ?>
                                                <span class="badge bg-secondary-subtle text-secondary border">—</span>
                                            <?php elseif ($rank === 0): ?>
                                                <span class="badge bg-warning text-dark"><i class="bi bi-award-fill"></i> #1</span>
                                            <?php elseif ($rank === 1): ?>
                                                <span class="badge bg-secondary text-white">#2</span>
                                            <?php elseif ($rank === 2): ?>
                                                <span class="badge bg-danger-subtle text-danger border">#3</span>
                                            <?php else: ?>
                                                <span class="text-muted">#<?= $rank + 1 ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="staff-avatar-sm" style="<?= $is_unassigned ? 'background: #6c757d;' : '' ?>">
                                                    <?= $is_unassigned ? 'CG' : getInitials($st['full_name']) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark"><?= htmlspecialchars($st['full_name']) ?></div>
                                                    <small class="text-muted"><?= $is_unassigned ? 'CHƯA GÁN' : 'NV-' . str_pad($st['id'], 3, '0', STR_PAD_LEFT) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light <?= $is_unassigned ? 'text-secondary border' : 'text-primary border border-primary-subtle' ?> px-2 py-1">
                                                <?= htmlspecialchars($st['position']) ?>
                                            </span>
                                        </td>
                                        <td><?= $is_unassigned ? '<span class="text-muted">-</span>' : (int)$st['experience'] . ' năm' ?></td>
                                        <td class="text-center fw-semibold"><?= $st_total ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                <?= $st_comp ?> ca
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex align-items-center justify-content-center gap-2">
                                                <span class="fw-bold small"><?= $st_rate ?>%</span>
                                                <div class="progress" style="width: 60px; height: 6px;">
                                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $st_rate ?>%"></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end pe-4">
                                            <span class="fw-bold text-success fs-6">
                                                <?= number_format((float)$st['total_revenue'], 0, ',', '.') ?> đ
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($active_tab === 'appointments'): ?>
            <!-- =============================================================
                 TAB 3: CHI TIẾT ĐƠN HÀNG & DOANH THU CHUẨN .SKILL (F7.2)
            ============================================================== -->

            <!-- THANH TÌM KIẾM, BỘ LỌC, SẮP XẾP VÀ PHÂN TRANG CHUẨN .SKILL -->
            <div class="card table-card bg-white mb-4">
                <div class="card-body p-3">
                    <form method="GET" action="analytics.php" class="row g-2 align-items-center">
                        <input type="hidden" name="tab" value="appointments">
                        <input type="hidden" name="range" value="<?= htmlspecialchars($range) ?>">
                        <input type="hidden" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                        <input type="hidden" name="to_date" value="<?= htmlspecialchars($to_date) ?>">

                        <!-- Tìm kiếm -->
                        <div class="col-md-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($search_q) ?>" placeholder="Tên khách, SĐT, Mã đơn...">
                            </div>
                        </div>

                        <!-- Lọc theo Trạng thái -->
                        <div class="col-md-2">
                            <select class="form-select" name="status">
                                <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>-- Tất cả trạng thái --</option>
                                <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>Hoàn thành (Đã thanh toán)</option>
                                <option value="in_progress" <?= $filter_status === 'in_progress' ? 'selected' : '' ?>>Đang làm</option>
                                <option value="confirmed" <?= $filter_status === 'confirmed' ? 'selected' : '' ?>>Đã duyệt</option>
                                <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>Chờ duyệt</option>
                                <option value="cancelled" <?= $filter_status === 'cancelled' ? 'selected' : '' ?>>Đã hủy</option>
                            </select>
                        </div>

                        <!-- Lọc theo Nhân viên -->
                        <div class="col-md-2">
                            <select class="form-select" name="staff_id">
                                <option value="0">-- Tất cả thợ --</option>
                                <option value="-1" <?= $filter_staff === -1 ? 'selected' : '' ?>>Chưa gán thợ</option>
                                <?php foreach ($all_staff_list as $ast): ?>
                                    <option value="<?= $ast['id'] ?>" <?= $filter_staff === (int)$ast['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($ast['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Lọc theo Nguồn -->
                        <div class="col-md-2">
                            <select class="form-select" name="source">
                                <option value="all" <?= $filter_source === 'all' ? 'selected' : '' ?>>-- Mọi nguồn đơn --</option>
                                <option value="walkin" <?= $filter_source === 'walkin' ? 'selected' : '' ?>>Tại quầy (Walk-in)</option>
                                <option value="web" <?= $filter_source === 'web' ? 'selected' : '' ?>>Đặt qua Web</option>
                            </select>
                        </div>

                        <!-- Sắp xếp -->
                        <div class="col-md-1">
                            <select class="form-select" name="sort">
                                <option value="date_desc" <?= $sort_by === 'date_desc' ? 'selected' : '' ?>>Mới nhất</option>
                                <option value="date_asc" <?= $sort_by === 'date_asc' ? 'selected' : '' ?>>Cũ nhất</option>
                                <option value="price_desc" <?= $sort_by === 'price_desc' ? 'selected' : '' ?>>Tiền cao nhất</option>
                                <option value="price_asc" <?= $sort_by === 'price_asc' ? 'selected' : '' ?>>Tiền thấp nhất</option>
                            </select>
                        </div>

                        <!-- Hiển thị / Trang -->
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
                            <button type="submit" class="btn btn-primary w-100" title="Tìm & Lọc"><i class="bi bi-funnel"></i></button>
                            <a href="analytics.php?tab=appointments&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" class="btn btn-outline-secondary" title="Reset bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- BẢNG CHI TIẾT ĐƠN HÀNG -->
            <div class="card table-card bg-white">
                <div class="card-header bg-white py-3 border-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-list-check me-2 text-primary"></i>Chi tiết đơn hàng (<?= $total_detail_records ?> kết quả)
                    </h5>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-light text-dark border">
                            Doanh thu thực thu trong kỳ: <strong><?= number_format($actual_revenue, 0, ',', '.') ?> đ</strong>
                        </span>
                        <div class="btn-group btn-group-sm">
                            <a href="<?= analytics_export_url('revenue_excel', $revenue_export_params) ?>" class="btn btn-outline-success" title="Xuất danh sách đang lọc ra Excel">
                                <i class="bi bi-file-earmark-excel-fill me-1"></i> Xuất Excel
                            </a>
                            <a href="<?= analytics_export_url('revenue_csv', $revenue_export_params) ?>" class="btn btn-outline-secondary" title="Xuất danh sách đang lọc ra CSV">
                                CSV
                            </a>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width: 70px;">Mã</th>
                                <th>Khách hàng</th>
                                <th>Dịch vụ sử dụng</th>
                                <th>Chuyên viên</th>
                                <th>Thời gian hẹn</th>
                                <th>Nguồn</th>
                                <th>Doanh thu</th>
                                <th class="text-end pe-4">Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($detailed_appointments)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="bi bi-search display-5 d-block mb-2 text-secondary"></i>
                                        Không tìm thấy lịch hẹn nào phù hợp với bộ lọc trong kỳ này.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($detailed_appointments as $app): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-muted">#<?= $app['id'] ?></td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($app['customer_name']) ?></div>
                                            <small class="text-muted"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($app['customer_phone']) ?></small>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($app['all_services_names']) ?></div>
                                            <?php if ((int)$app['total_duration'] > 0): ?>
                                                <small class="text-muted"><i class="bi bi-clock me-1"></i><?= (int)$app['total_duration'] ?> phút</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($app['staff_name'])): ?>
                                                <span class="badge bg-light text-primary border border-primary-subtle">
                                                    <i class="bi bi-person me-1"></i><?= htmlspecialchars($app['staff_name']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Chưa gán</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= date('d/m/Y', strtotime($app['appointment_date'])) ?></div>
                                            <small class="text-muted"><?= substr($app['appointment_time'], 0, 5) ?></small>
                                        </td>
                                        <td>
                                            <?php if (!empty($app['is_walkin'])): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle">Tại quầy</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Web</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="fw-bold <?= $app['status'] === 'completed' ? 'text-success' : 'text-dark' ?>">
                                                <?= number_format((float)$app['total_price'], 0, ',', '.') ?> đ
                                            </span>
                                        </td>
                                        <td class="text-end pe-4">
                                            <?php
                                            $badge_class = match ($app['status']) {
                                                'confirmed'   => 'badge-confirmed',
                                                'in_progress' => 'badge-in_progress',
                                                'completed'   => 'badge-completed',
                                                'cancelled'   => 'badge-cancelled',
                                                default       => 'badge-pending'
                                            };
                                            $status_label = match ($app['status']) {
                                                'confirmed'   => 'Đã duyệt',
                                                'in_progress' => 'Đang làm',
                                                'completed'   => 'Hoàn thành',
                                                'cancelled'   => 'Đã hủy',
                                                default       => 'Chờ duyệt'
                                            };
                                            ?>
                                            <span class="badge <?= $badge_class ?> px-2 py-1"><?= $status_label ?></span>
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
                            Hiển thị từ <strong><?= $offset + 1 ?></strong> đến <strong><?= min($offset + $limit, $total_detail_records) ?></strong> trên tổng số <strong><?= $total_detail_records ?></strong> đơn
                        </span>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=appointments&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>&page=<?= $page - 1 ?>&q=<?= urlencode($search_q) ?>&status=<?= $filter_status ?>&staff_id=<?= $filter_staff ?>&source=<?= $filter_source ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>">&laquo; Trước</a>
                                </li>
                                <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?tab=appointments&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>&page=<?= $p ?>&q=<?= urlencode($search_q) ?>&status=<?= $filter_status ?>&staff_id=<?= $filter_staff ?>&source=<?= $filter_source ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?tab=appointments&range=<?= $range ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>&page=<?= $page + 1 ?>&q=<?= urlencode($search_q) ?>&status=<?= $filter_status ?>&staff_id=<?= $filter_staff ?>&source=<?= $filter_source ?>&sort=<?= $sort_by ?>&limit=<?= $per_page_param ?>">Sau &raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- JavaScript khởi tạo Biểu đồ Chart.js -->
    <script>
        // Toggle input từ ngày / đến ngày khi chọn "Tùy chỉnh khoảng ngày"
        const rangeSelect = document.getElementById('rangeSelect');
        const fromDateCol = document.getElementById('fromDateCol');
        const toDateCol   = document.getElementById('toDateCol');

        if (rangeSelect) {
            rangeSelect.addEventListener('change', function() {
                if (this.value === 'custom') {
                    fromDateCol.style.display = 'block';
                    toDateCol.style.display   = 'block';
                } else {
                    fromDateCol.style.display = 'none';
                    toDateCol.style.display   = 'none';
                }
            });
        }

        <?php if ($active_tab === 'overview'): ?>
            // 1. Biểu đồ Timeline Doanh thu & Ca hoàn tất
            const ctxTimeline = document.getElementById('revenueTimelineChart').getContext('2d');
            const dates = <?= json_encode($chart_dates) ?>;
            const revenues = <?= json_encode($chart_revenues) ?>;
            const completedCounts = <?= json_encode($chart_completed) ?>;

            new Chart(ctxTimeline, {
                type: 'bar',
                data: {
                    labels: dates.length > 0 ? dates : ['Chưa có dữ liệu'],
                    datasets: [
                        {
                            label: 'Doanh thu (VNĐ)',
                            data: revenues.length > 0 ? revenues : [0],
                            backgroundColor: 'rgba(25, 135, 84, 0.7)',
                            borderColor: '#198754',
                            borderWidth: 1,
                            yAxisID: 'y'
                        },
                        {
                            label: 'Ca hoàn thành',
                            data: completedCounts.length > 0 ? completedCounts : [0],
                            type: 'line',
                            borderColor: '#0d6efd',
                            backgroundColor: '#0d6efd',
                            borderWidth: 2,
                            tension: 0.3,
                            yAxisID: 'y1'
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            ticks: {
                                callback: function(value) {
                                    return value.toLocaleString('vi-VN') + ' đ';
                                }
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            grid: { drawOnChartArea: false },
                            ticks: { stepSize: 1 }
                        }
                    }
                }
            });

            // 2. Biểu đồ Donut Tỷ lệ trạng thái
            const ctxStatus = document.getElementById('statusDonutChart').getContext('2d');
            new Chart(ctxStatus, {
                type: 'doughnut',
                data: {
                    labels: ['Hoàn thành', 'Đang làm', 'Đã duyệt', 'Chờ duyệt', 'Đã hủy'],
                    datasets: [{
                        data: [
                            <?= $completed_app ?>,
                            <?= $in_progress_app ?>,
                            <?= $confirmed_app ?>,
                            <?= $pending_app ?>,
                            <?= $cancelled_app ?>
                        ],
                        backgroundColor: ['#198754', '#0dcaf0', '#0d6efd', '#ffc107', '#dc3545'],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    }
                }
            });
        <?php endif; ?>
    </script>

    <!-- Chuông & Thông báo thời gian thực (M6 - F6.5) -->
    <script src="../js/realtime_notifications.js"></script>

</body>

</html>
