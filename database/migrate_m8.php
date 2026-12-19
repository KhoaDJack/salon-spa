<?php
require_once __DIR__ . '/../config/db.php';

try {
    // 1. Tạo bảng system_settings nếu chưa có
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `system_settings` (
            `setting_key` VARCHAR(50) PRIMARY KEY,
            `setting_value` TEXT NOT NULL,
            `description` VARCHAR(255) NULL,
            `group_name` VARCHAR(50) DEFAULT 'general',
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "TABLE system_settings VERIFIED.\n";

    // Kiểm tra xem cột group_name đã có chưa
    $cols = $pdo->query("SHOW COLUMNS FROM system_settings LIKE 'group_name'")->fetchAll();
    if (empty($cols)) {
        $pdo->exec("ALTER TABLE system_settings ADD COLUMN `group_name` VARCHAR(50) DEFAULT 'general' AFTER `description`");
        echo "ADDED COLUMN group_name TO system_settings.\n";
    }

    // 2. Chèn các cấu hình mặc định cho F8.1, F8.2, F8.3
    $default_settings = [
        // F8.1: Cấu hình thời gian vận hành
        'open_time'                 => ['08:00', 'Giờ mở cửa đón khách hằng ngày', 'operating'],
        'close_time'                => ['21:00', 'Giờ đóng cửa salon hằng ngày', 'operating'],
        'slot_duration'             => ['30', 'Thời lượng bước nhảy khung giờ hẹn (phút)', 'operating'],
        'closed_days'               => ['none', 'Ngày nghỉ cố định trong tuần (none hoặc Sunday/Monday...)', 'operating'],
        'holiday_dates'             => ['2026-01-01,2026-04-30,2026-05-01,2026-09-02', 'Danh sách ngày nghỉ lễ/đột xuất (YYYY-MM-DD cách nhau dấu phẩy)', 'operating'],
        
        // F8.2: Quy tắc đặt & hủy lịch
        'min_booking_advance_hours' => ['1', 'Thời gian đặt trước tối thiểu trước giờ hẹn (giờ)', 'rules'],
        'max_booking_advance_days'  => ['30', 'Số ngày tối đa cho phép khách đặt lịch trước (ngày)', 'rules'],
        'cancel_limit_hours'        => ['2', 'Số tiếng tối thiểu cho phép tự hủy lịch trước giờ hẹn', 'rules'],
        
        // F8.3: Thông tin tiệm & Thương hiệu
        'salon_name'                => ['Luna Beauty & Spa', 'Tên thương hiệu salon', 'branding'],
        'salon_slogan'              => ['Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn', 'Khẩu hiệu / Slogan thương hiệu', 'branding'],
        'salon_hotline'             => ['0900 000 000', 'Số Hotline liên hệ chính', 'branding'],
        'salon_email'               => ['contact@salonspa.vn', 'Email liên hệ của salon', 'branding'],
        'salon_address'             => ['123 Đường ABC, Phường 1, Quận 1, TP. Hồ Chí Minh', 'Địa chỉ cơ sở chính', 'branding'],
        'salon_google_maps'         => ['https://maps.google.com', 'Link hoặc mã nhúng bản đồ Google Maps', 'branding'],
        'salon_facebook'            => ['https://facebook.com/salonspa', 'Link Fanpage Facebook', 'branding'],
        'salon_zalo'                => ['https://zalo.me/0900000000', 'Link hoặc SĐT Zalo', 'branding'],
        'salon_logo'                => ['', 'Đường dẫn ảnh Logo thương hiệu', 'branding'],
        'salon_banner'              => ['', 'Đường dẫn ảnh Banner trang chủ', 'branding']
    ];

    $stmt = $pdo->prepare("
        INSERT INTO system_settings (setting_key, setting_value, description, group_name)
        VALUES (:key, :val, :desc, :group)
        ON DUPLICATE KEY UPDATE 
            `description` = VALUES(`description`),
            `group_name` = VALUES(`group_name`)
    ");

    foreach ($default_settings as $k => $info) {
        $stmt->execute([
            ':key'   => $k,
            ':val'   => $info[0],
            ':desc'  => $info[1],
            ':group' => $info[2]
        ]);
    }

    echo "ALL DEFAULT SETTINGS SEEDED SUCCESSFULLY FOR M8!\n";
} catch (PDOException $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
}
