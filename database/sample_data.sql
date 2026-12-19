-- ========================================================
-- FILE CHÈN DỮ LIỆU MẪU CHO SALON & SPA
-- Cơ sở dữ liệu: salon_spa (MariaDB / MySQL)
-- ========================================================

USE `salon_spa`;

-- 1. DỮ LIỆU MẪU CHO BẢNG `services` (Danh mục dịch vụ)
INSERT INTO `services` (`id`, `name`, `description`, `price`, `duration`, `status`) VALUES
(1, 'Cắt tóc', 'Cắt và tạo kiểu tóc phù hợp với khuôn mặt và phong cách của khách hàng.', 100000.00, 30, 1),
(2, 'Gội đầu dưỡng sinh', 'Gội đầu kết hợp massage và chăm sóc da đầu giúp thư giãn và giảm căng thẳng.', 150000.00, 45, 1),
(3, 'Chăm sóc da', 'Làm sạch và chăm sóc da với quy trình phù hợp với nhu cầu của khách hàng.', 250000.00, 60, 1),
(4, 'Nhuộm tóc', 'Tạo màu tóc theo phong cách và mong muốn của khách hàng.', 500000.00, 120, 1),
(5, 'Massage thư giãn', 'Dịch vụ massage giúp thư giãn cơ thể và giảm căng thẳng.', 300000.00, 60, 1),
(6, 'Chăm sóc tóc', 'Phục hồi và chăm sóc tóc hư tổn, giúp tóc khỏe và mềm mại hơn.', 350000.00, 75, 1)
ON DUPLICATE KEY UPDATE 
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `price` = VALUES(`price`),
    `duration` = VALUES(`duration`),
    `status` = VALUES(`status`);

-- 2. DỮ LIỆU MẪU CHO BẢNG `staff` (Danh sách nhân viên / thợ)
INSERT INTO `staff` (`id`, `full_name`, `phone`, `email`, `position`, `experience`, `status`) VALUES
(1, 'Minh Nguyễn', '0901234567', 'minh.nguyen@example.com', 'Thợ cắt tóc', 5, 1),
(2, 'Lan Trần', '0912345678', 'lan.tran@example.com', 'Chuyên viên Spa', 4, 1),
(3, 'Hoàng Phạm', '0923456789', 'hoang.pham@example.com', 'Kỹ thuật viên', 3, 1),
(4, 'Thảo Nguyễn', '0934567890', 'thao.nguyen@example.com', 'Chuyên viên Spa', 4, 1)
ON DUPLICATE KEY UPDATE
    `full_name` = VALUES(`full_name`),
    `phone` = VALUES(`phone`),
    `email` = VALUES(`email`),
    `position` = VALUES(`position`),
    `experience` = VALUES(`experience`),
    `status` = VALUES(`status`);

-- 3. DỮ LIỆU TÀI KHOẢN ĐĂNG NHẬP (Bảng `users`)
-- Mật khẩu mặc định đều là: 123 (đã mã hóa BCRYPT an toàn)
INSERT INTO `users` (`id`, `username`, `password`, `full_name`, `email`, `phone`, `role`, `staff_id`) VALUES
(1, 'admin', '$2y$12$GdY9soVO4YTz0OxbA7kxV.S8.Oh15Q9iZJ7rMp7v7oYKVcouqFrbC', 'Quản Trị Viên', 'admin@salonspa.com', '0988888888', 'admin', NULL),
(2, 'staff', '$2y$12$GdY9soVO4YTz0OxbA7kxV.S8.Oh15Q9iZJ7rMp7v7oYKVcouqFrbC', 'Minh Nguyễn (Thợ)', 'minh.nguyen@example.com', '0901234567', 'staff', 1)
ON DUPLICATE KEY UPDATE
    `username` = VALUES(`username`),
    `password` = VALUES(`password`),
    `full_name` = VALUES(`full_name`),
    `role` = VALUES(`role`),
    `staff_id` = VALUES(`staff_id`);
