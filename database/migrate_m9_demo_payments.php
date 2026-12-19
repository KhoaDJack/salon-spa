<?php
require_once __DIR__ . '/../config/db.php';

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `demo_payments` (
            `appointment_id` INT NOT NULL,
            `token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            `status` ENUM('pending', 'paid') NOT NULL DEFAULT 'pending',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `paid_at` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`appointment_id`),
            UNIQUE KEY `uq_demo_payments_token_hash` (`token_hash`),
            CONSTRAINT `fk_demo_payments_appointment`
                FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "TABLE demo_payments CREATED OR ALREADY EXISTS.\n";
} catch (PDOException $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "MIGRATION ERROR: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
