-- =========================================================================
-- SCRIPT NÂNG CẤP CƠ SỞ DỮ LIỆU SALON & SPA (THEO BƯỚC 5: M1 -> M8 & .SKILL)
-- Chạy trên: MariaDB / MySQL (qua HeidiSQL)
-- Đặc điểm: AN TOÀN TUYỆT ĐỐI - KHÔNG MẤT DỮ LIỆU CŨ, TỰ ĐỘNG ĐỒNG BỘ DỮ LIỆU
-- =========================================================================

USE `salon_spa`;

-- -------------------------------------------------------------------------
-- 1. MÔ-ĐUN M1: TẠO BẢNG DANH MỤC DỊCH VỤ (`categories`) (F1.4)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL COMMENT 'Tên danh mục nhóm dịch vụ',
    `description` TEXT NULL COMMENT 'Mô tả nhóm dịch vụ',
    `icon` VARCHAR(50) DEFAULT '✨' COMMENT 'Icon hiển thị (Emoji hoặc FontAwesome)',
    `status` TINYINT(1) DEFAULT 1 COMMENT '1: Hoạt động, 0: Tạm ẩn',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chèn danh mục mẫu nếu chưa có
INSERT INTO `categories` (`id`, `name`, `description`, `icon`, `status`) VALUES
(1, 'Cắt & Tạo Kiểu Tóc', 'Các dịch vụ cắt tóc nam, nữ, trẻ em và tạo kiểu chuyên nghiệp.', '✂️', 1),
(2, 'Gội Đầu & Dưỡng Sinh', 'Quy trình gội đầu thư giãn, massage cổ vai gáy và chăm sóc da đầu.', '🧴', 1),
(3, 'Chăm Sóc Da & Spa', 'Thư giãn cơ thể, chăm sóc da mặt chuyên sâu bằng thảo dược.', '💆‍♀️', 1),
(4, 'Uốn, Duỗi & Nhuộm Màu', 'Dịch vụ tạo màu, uốn xoăn và phục hồi cấu trúc tóc cao cấp.', '💇', 1)
ON DUPLICATE KEY UPDATE 
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `icon` = VALUES(`icon`);

-- Nâng cấp bảng `services`: Thêm category_id, image, is_featured và khóa ngoại tới `categories`
ALTER TABLE `services` 
    ADD COLUMN IF NOT EXISTS `category_id` INT NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `image` VARCHAR(255) NULL AFTER `duration`,
    ADD COLUMN IF NOT EXISTS `is_featured` TINYINT(1) DEFAULT 0 AFTER `status`,
    ADD INDEX IF NOT EXISTS `idx_services_category` (`category_id`),
    ADD CONSTRAINT IF NOT EXISTS `fk_services_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Gán category mặc định cho các dịch vụ cũ hiện có
UPDATE `services` SET `category_id` = 1 WHERE `id` IN (1, 6) AND `category_id` IS NULL;
UPDATE `services` SET `category_id` = 2 WHERE `id` = 2 AND `category_id` IS NULL;
UPDATE `services` SET `category_id` = 3 WHERE `id` IN (3, 5) AND `category_id` IS NULL;
UPDATE `services` SET `category_id` = 4 WHERE `id` = 4 AND `category_id` IS NULL;


-- -------------------------------------------------------------------------
-- 2. MÔ-ĐUN M2: HỖ TRỢ ĐẶT NHIỀU DỊCH VỤ (`appointment_services`) (F2.1)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointment_services` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_id` INT NOT NULL,
    `service_id` INT NOT NULL,
    `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Giá tại thời điểm đặt',
    `duration` INT NOT NULL DEFAULT 0 COMMENT 'Thời lượng tại thời điểm đặt (phút)',
    INDEX (`appointment_id`),
    INDEX (`service_id`),
    CONSTRAINT `fk_app_services_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_app_services_service` FOREIGN KEY (`service_id`) REFERENCES `services`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nâng cấp bảng `appointments`: Liên kết user_id, tổng tiền, tổng thời lượng, đơn Walk-in, ghi chú nội bộ
ALTER TABLE `appointments`
    ADD COLUMN IF NOT EXISTS `user_id` INT(11) NULL DEFAULT NULL COMMENT 'Liên kết tài khoản thành viên (NULL nếu khách vãng lai)' AFTER `id`,
    ADD COLUMN IF NOT EXISTS `total_price` DECIMAL(12,2) DEFAULT 0.00 AFTER `service_id`,
    ADD COLUMN IF NOT EXISTS `total_duration` INT DEFAULT 0 AFTER `total_price`,
    ADD COLUMN IF NOT EXISTS `is_walkin` TINYINT(1) DEFAULT 0 COMMENT '1: Khách quầy, 0: Khách web' AFTER `note`,
    ADD COLUMN IF NOT EXISTS `internal_notes` TEXT NULL COMMENT 'Ghi chú kỹ thuật nội bộ (F4.7)' AFTER `is_walkin`,
    MODIFY COLUMN `staff_id` INT(11) NULL DEFAULT NULL,
    MODIFY COLUMN `status` ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    ADD INDEX IF NOT EXISTS `idx_appointments_user` (`user_id`),
    ADD INDEX IF NOT EXISTS `idx_appointments_staff_datetime` (`staff_id`, `appointment_date`, `appointment_time`),
    ADD INDEX IF NOT EXISTS `idx_appointments_customer_phone` (`customer_phone`),
    ADD CONSTRAINT IF NOT EXISTS `fk_appointments_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Đồng bộ lịch hẹn cũ sang bảng chi tiết `appointment_services` nếu chưa có
INSERT INTO `appointment_services` (`appointment_id`, `service_id`, `price`, `duration`)
SELECT a.id, a.service_id, COALESCE(s.price, 0), COALESCE(s.duration, 0)
FROM `appointments` a
JOIN `services` s ON a.service_id = s.id
WHERE NOT EXISTS (
    SELECT 1 FROM `appointment_services` aps WHERE aps.appointment_id = a.id
);

-- Cập nhật tổng tiền và thời lượng cho các đơn cũ
UPDATE `appointments` a
JOIN `services` s ON a.service_id = s.id
SET a.total_price = s.price, a.total_duration = s.duration
WHERE a.total_price IS NULL OR a.total_price = 0;


-- -------------------------------------------------------------------------
-- 3. MÔ-ĐUN M3: NHẬT KÝ VÒNG ĐỜI LỊCH HẸN (`appointment_logs` - AUDIT LOG) (F3.7)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointment_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_id` INT NOT NULL,
    `action` VARCHAR(100) NOT NULL COMMENT 'Hành động: Tạo lịch, Duyệt lịch, Bắt đầu làm, Hoàn thành, Hủy, Đổi thợ',
    `old_status` VARCHAR(50) NULL,
    `new_status` VARCHAR(50) NULL,
    `performed_by` VARCHAR(100) DEFAULT 'Khách hàng' COMMENT 'Ai thực hiện: Khách hàng / Admin / Tên nhân viên',
    `note` TEXT NULL COMMENT 'Lý do hoặc ghi chú thay đổi',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (`appointment_id`),
    CONSTRAINT `fk_app_logs_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------------------
-- 3.5. MÔ-ĐUN M4: NÂNG CẤP BẢNG CA TRỰC (`work_shifts`) (F4.3, F4.4)
-- -------------------------------------------------------------------------
ALTER TABLE `work_shifts`
    ADD COLUMN IF NOT EXISTS `confirmed_at` DATETIME NULL DEFAULT NULL COMMENT 'Thời điểm nhân viên xác nhận vào ca' AFTER `status`,
    ADD COLUMN IF NOT EXISTS `note` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Ghi chú ca trực' AFTER `confirmed_at`;


-- -------------------------------------------------------------------------
-- 4. MÔ-ĐUN M6: ĐÁNH GIÁ & CHẤM SAO TỪ KHÁCH HÀNG (`reviews`) (F6.1 - F6.3)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_id` INT NOT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `customer_phone` VARCHAR(20) NOT NULL,
    `staff_id` INT NULL,
    `rating` TINYINT(1) NOT NULL DEFAULT 5 COMMENT 'Chấm điểm từ 1 đến 5 sao',
    `comment` TEXT NULL COMMENT 'Cảm nhận & phản hồi của khách hàng',
    `status` ENUM('pending', 'approved', 'hidden') DEFAULT 'approved' COMMENT 'Trạng thái kiểm duyệt của Admin',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_reviews_appointment` (`appointment_id`),
    INDEX (`staff_id`),
    CONSTRAINT `fk_reviews_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reviews_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- -------------------------------------------------------------------------
-- 5. MÔ-ĐUN M8: CẤU HÌNH HỆ THỐNG & QUY TẮC TIỆM (`system_settings`) (F8.1 - F8.3)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(50) PRIMARY KEY,
    `setting_value` TEXT NOT NULL,
    `description` VARCHAR(255) NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cài đặt thông số mặc định cho tiệm
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('salon_name', 'Luna Beauty & Spa', 'Tên thương hiệu hiển thị trên toàn hệ thống'),
('salon_hotline', '0900 000 000', 'Số hotline liên hệ'),
('salon_email', 'salon@example.com', 'Email nhận thông báo'),
('salon_address', '123 Đường ABC, Phường 1, Quận 1, TP. Hồ Chí Minh', 'Địa chỉ cửa hàng'),
('open_time', '08:00', 'Giờ mở cửa đón khách'),
('close_time', '20:00', 'Giờ đóng cửa'),
('slot_duration', '30', 'Bước nhảy khung giờ chọn slot (phút)'),
('cancel_limit_hours', '2', 'Số tiếng tối thiểu cho phép khách tự hủy lịch trước giờ hẹn')
ON DUPLICATE KEY UPDATE 
    `description` = VALUES(`description`);

-- -------------------------------------------------------------------------
-- THỦ TỤC LƯU TRỮ (STORED PROCEDURES) THEO QUY CHUẨN .SKILL
-- -------------------------------------------------------------------------

DELIMITER $$

-- Thủ tục 1: Cập nhật trạng thái lịch hẹn kèm tự động ghi Audit Log
DROP PROCEDURE IF EXISTS `sp_update_appointment_status`$$
CREATE PROCEDURE `sp_update_appointment_status`(
    IN p_appointment_id INT,
    IN p_new_status VARCHAR(50),
    IN p_performed_by VARCHAR(100),
    IN p_note TEXT
)
BEGIN
    DECLARE v_old_status VARCHAR(50);
    
    -- Lấy trạng thái hiện tại
    SELECT `status` INTO v_old_status FROM `appointments` WHERE `id` = p_appointment_id LIMIT 1;
    
    -- Cập nhật trạng thái mới
    UPDATE `appointments` SET `status` = p_new_status WHERE `id` = p_appointment_id;
    
    -- Ghi nhật ký vào bảng audit log
    INSERT INTO `appointment_logs` (`appointment_id`, `action`, `old_status`, `new_status`, `performed_by`, `note`)
    VALUES (p_appointment_id, CONCAT('Chuyển trạng thái sang: ', p_new_status), v_old_status, p_new_status, p_performed_by, p_note);
END$$

-- Thủ tục 2: Lấy thống kê tổng quan Dashboard (M7)
DROP PROCEDURE IF EXISTS `sp_get_dashboard_stats`$$
CREATE PROCEDURE `sp_get_dashboard_stats`()
BEGIN
    SELECT 
        (SELECT COUNT(*) FROM `appointments`) AS total_appointments,
        (SELECT COUNT(*) FROM `appointments` WHERE `status` = 'pending') AS pending_appointments,
        (SELECT COUNT(*) FROM `appointments` WHERE `status` = 'confirmed') AS confirmed_appointments,
        (SELECT COUNT(*) FROM `appointments` WHERE `status` = 'in_progress') AS in_progress_appointments,
        (SELECT COUNT(*) FROM `appointments` WHERE `status` = 'completed') AS completed_appointments,
        (SELECT COUNT(*) FROM `appointments` WHERE `status` = 'cancelled') AS cancelled_appointments,
        (SELECT COALESCE(SUM(total_price), 0) FROM `appointments` WHERE `status` = 'completed') AS total_revenue,
        (SELECT COUNT(*) FROM `services` WHERE `status` = 1) AS active_services,
        (SELECT COUNT(*) FROM `staff` WHERE `status` = 1) AS active_staff;
END$$

DELIMITER ;

-- =========================================================================
-- HOÀN TẤT NÂNG CẤP! DỮ LIỆU ĐÃ SẴN SÀNG CHO BƯỚC 5 (M1 -> M8).
-- =========================================================================
