<?php
require_once __DIR__ . '/../config/db.php';

try {
    // 1. Tạo bảng customer_blacklist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `customer_blacklist` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `phone` VARCHAR(20) NOT NULL UNIQUE,
            `customer_name` VARCHAR(100) NULL,
            `reason` TEXT NULL,
            `created_by` VARCHAR(100) DEFAULT 'Admin',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "TABLE customer_blacklist CREATED OR ALREADY EXISTS.\n";

    // 2. Nâng cấp bảng users: mở rộng enum role và thêm status
    // Kiểm tra xem status đã có trong users chưa
    $cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'status'")->fetchAll();
    if (empty($cols)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN `status` TINYINT(1) NOT NULL DEFAULT 1 AFTER `staff_id`");
        echo "ADDED COLUMN status TO users.\n";
    }

    // Cập nhật ENUM role
    $pdo->exec("ALTER TABLE users MODIFY COLUMN `role` ENUM('admin','manager','receptionist','staff','customer') NOT NULL DEFAULT 'customer'");
    echo "UPDATED ENUM role IN users.\n";

    // 3. Thêm cột avatar vào users nếu chưa có (F5.2)
    $avatar_cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar'")->fetchAll();
    if (empty($avatar_cols)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN `avatar` VARCHAR(255) NULL AFTER `phone`");
        echo "ADDED COLUMN avatar TO users.\n";
    }

    echo "ALL MIGRATIONS COMPLETED SUCCESSFULLY!\n";
} catch (PDOException $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
}
