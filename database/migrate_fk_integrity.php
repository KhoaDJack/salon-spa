<?php
/**
 * Migration Đợt 1 – Chuẩn hóa toàn vẹn khóa ngoại & liên kết khách hàng (Góp ý #9 & #10)
 * An toàn chạy lại nhiều lần (idempotent), không làm mất dữ liệu hiện có.
 */
require_once __DIR__ . '/../config/db.php';

function fk_info(PDO $pdo, string $table, string $constraint): ?array {
    $stmt = $pdo->prepare("
        SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
               rc.UPDATE_RULE, rc.DELETE_RULE
        FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
          ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
         AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
         AND k.TABLE_NAME = rc.TABLE_NAME
        WHERE k.CONSTRAINT_SCHEMA = DATABASE()
          AND k.TABLE_NAME = :tbl
          AND k.CONSTRAINT_NAME = :cname
        LIMIT 1
    ");
    $stmt->execute([':tbl' => $table, ':cname' => $constraint]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function index_exists(PDO $pdo, string $table, string $indexName): bool {
    $stmt = $pdo->prepare("
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :tbl
          AND INDEX_NAME = :idx
        LIMIT 1
    ");
    $stmt->execute([':tbl' => $table, ':idx' => $indexName]);
    return (bool)$stmt->fetchColumn();
}

function column_exists(PDO $pdo, string $table, string $col): bool {
    $stmt = $pdo->prepare("
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :tbl
          AND COLUMN_NAME = :col
        LIMIT 1
    ");
    $stmt->execute([':tbl' => $table, ':col' => $col]);
    return (bool)$stmt->fetchColumn();
}

try {
    echo "=== BAT DAU MIGRATION DOT 1 (#9 & #10) ===\n";

    // ------------------------------------------------------------------
    // 1. GOP Y #9: Doi fk_app_services_service sang ON DELETE RESTRICT
    // ------------------------------------------------------------------
    $fkAps = fk_info($pdo, 'appointment_services', 'fk_app_services_service');
    if ($fkAps) {
        if ($fkAps['DELETE_RULE'] !== 'RESTRICT' || $fkAps['UPDATE_RULE'] !== 'CASCADE') {
            $pdo->exec("ALTER TABLE `appointment_services` DROP FOREIGN KEY `fk_app_services_service`");
            $pdo->exec("
                ALTER TABLE `appointment_services`
                ADD CONSTRAINT `fk_app_services_service`
                FOREIGN KEY (`service_id`) REFERENCES `services`(`id`)
                ON DELETE RESTRICT ON UPDATE CASCADE
            ");
            echo "[OK] Updated fk_app_services_service: ON DELETE RESTRICT, ON UPDATE CASCADE.\n";
        } else {
            echo "[SKIP] fk_app_services_service already ON DELETE RESTRICT, ON UPDATE CASCADE.\n";
        }
    } else {
        $pdo->exec("
            ALTER TABLE `appointment_services`
            ADD CONSTRAINT `fk_app_services_service`
            FOREIGN KEY (`service_id`) REFERENCES `services`(`id`)
            ON DELETE RESTRICT ON UPDATE CASCADE
        ");
        echo "[OK] Added fk_app_services_service: ON DELETE RESTRICT, ON UPDATE CASCADE.\n";
    }

    // ------------------------------------------------------------------
    // 2. GOP Y #10 (y 1): Them FK services.category_id -> categories(id)
    // ------------------------------------------------------------------
    // Don sach category_id khong hop le (neu co) truoc khi gan FK
    $cleaned = $pdo->exec("
        UPDATE `services` s
        LEFT JOIN `categories` c ON s.category_id = c.id
        SET s.category_id = NULL
        WHERE s.category_id IS NOT NULL AND c.id IS NULL
    ");
    if ($cleaned > 0) {
        echo "[INFO] Cleaned $cleaned orphan services.category_id -> NULL.\n";
    }

    if (!index_exists($pdo, 'services', 'idx_services_category')) {
        $pdo->exec("ALTER TABLE `services` ADD INDEX `idx_services_category` (`category_id`)");
        echo "[OK] Added index idx_services_category.\n";
    }

    if (!fk_info($pdo, 'services', 'fk_services_category')) {
        $pdo->exec("
            ALTER TABLE `services`
            ADD CONSTRAINT `fk_services_category`
            FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`)
            ON DELETE SET NULL ON UPDATE CASCADE
        ");
        echo "[OK] Added FK fk_services_category (ON DELETE SET NULL, ON UPDATE CASCADE).\n";
    } else {
        echo "[SKIP] fk_services_category already exists.\n";
    }

    // ------------------------------------------------------------------
    // 3. GOP Y #10 (y 2): Them appointments.user_id -> users(id) (NULL cho khach vang lai)
    // ------------------------------------------------------------------
    if (!column_exists($pdo, 'appointments', 'user_id')) {
        $pdo->exec("
            ALTER TABLE `appointments`
            ADD COLUMN `user_id` INT(11) NULL DEFAULT NULL COMMENT 'Lien ket tai khoan thanh vien (NULL neu khach vang lai)' AFTER `id`
        ");
        echo "[OK] Added column appointments.user_id.\n";
    } else {
        echo "[SKIP] Column appointments.user_id already exists.\n";
    }

    if (!index_exists($pdo, 'appointments', 'idx_appointments_user')) {
        $pdo->exec("ALTER TABLE `appointments` ADD INDEX `idx_appointments_user` (`user_id`)");
        echo "[OK] Added index idx_appointments_user.\n";
    }

    if (!fk_info($pdo, 'appointments', 'fk_appointments_user')) {
        $pdo->exec("
            ALTER TABLE `appointments`
            ADD CONSTRAINT `fk_appointments_user`
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
            ON DELETE SET NULL ON UPDATE CASCADE
        ");
        echo "[OK] Added FK fk_appointments_user (ON DELETE SET NULL, ON UPDATE CASCADE).\n";
    } else {
        echo "[SKIP] fk_appointments_user already exists.\n";
    }

    // Backfill cac don cu khop SDT voi tai khoan customer
    $linked = $pdo->exec("
        UPDATE `appointments` a
        JOIN `users` u ON a.customer_phone = u.phone AND u.role = 'customer'
        SET a.user_id = u.id
        WHERE a.user_id IS NULL
    ");
    echo "[OK] Backfilled appointments.user_id for $linked existing appointment(s).\n";

    // ------------------------------------------------------------------
    // 4. Toi uu chi muc (Index) cho kiem tra trung lich, tra cuu & CRM
    // ------------------------------------------------------------------
    if (!index_exists($pdo, 'appointments', 'idx_appointments_staff_datetime')) {
        $pdo->exec("ALTER TABLE `appointments` ADD INDEX `idx_appointments_staff_datetime` (`staff_id`, `appointment_date`, `appointment_time`)");
        echo "[OK] Added index idx_appointments_staff_datetime.\n";
    }
    if (!index_exists($pdo, 'appointments', 'idx_appointments_customer_phone')) {
        $pdo->exec("ALTER TABLE `appointments` ADD INDEX `idx_appointments_customer_phone` (`customer_phone`)");
        echo "[OK] Added index idx_appointments_customer_phone.\n";
    }
    if (!index_exists($pdo, 'users', 'idx_users_phone')) {
        $pdo->exec("ALTER TABLE `users` ADD INDEX `idx_users_phone` (`phone`)");
        echo "[OK] Added index idx_users_phone.\n";
    }

    echo "=== HOAN TAT MIGRATION DOT 1 ===\n";
} catch (PDOException $e) {
    fwrite(STDERR, "MIGRATION ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
