-- MariaDB dump 10.20-13.0.2-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: salon_spa
-- ------------------------------------------------------
-- Server version	13.0.2-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Current Database: `salon_spa`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `salon_spa` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `salon_spa`;

--
-- Table structure for table `appointment_logs`
--

DROP TABLE IF EXISTS `appointment_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `appointment_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL COMMENT 'Hành động: Tạo lịch, Duyệt lịch, Bắt đầu làm, Hoàn thành, Hủy, Đổi thợ',
  `old_status` varchar(50) DEFAULT NULL,
  `new_status` varchar(50) DEFAULT NULL,
  `performed_by` varchar(100) DEFAULT 'Khách hàng' COMMENT 'Ai thực hiện: Khách hàng / Admin / Tên nhân viên',
  `note` text DEFAULT NULL COMMENT 'Lý do hoặc ghi chú thay đổi',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `appointment_id` (`appointment_id`),
  CONSTRAINT `fk_app_logs_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=235 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointment_logs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `appointment_logs` WRITE;
/*!40000 ALTER TABLE `appointment_logs` DISABLE KEYS */;
INSERT INTO `appointment_logs` VALUES
(3,4,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 3 dịch vụ. Tổng: 500.000 VNĐ','2026-10-27 07:56:04'),
(4,4,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-10-27 07:58:41'),
(5,4,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-10-27 08:01:42'),
(6,4,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-10-27 08:01:44'),
(7,4,'Điều chỉnh lịch/Đổi thợ',NULL,NULL,'Quản Trị Viên','Dời sang ngày 2026-10-28 lúc 10:30. Ghi chú: ','2026-10-27 08:01:51'),
(8,4,'Chuyển trạng thái sang: confirmed','completed','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-10-27 08:35:31'),
(9,5,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 4 dịch vụ. Tổng: 700.000 VNĐ','2026-11-02 11:15:22'),
(10,5,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 11:26:25'),
(11,5,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 11:26:31'),
(12,5,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 11:26:35'),
(13,4,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 11:26:44'),
(14,4,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 11:26:47'),
(15,6,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 1 dịch vụ. Tổng: 80.000 VNĐ','2026-11-02 12:30:56'),
(16,7,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 1 dịch vụ. Tổng: 80.000 VNĐ','2026-11-02 12:31:01'),
(17,6,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:02'),
(18,6,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:07'),
(19,6,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:08'),
(20,7,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:09'),
(21,7,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:10'),
(22,7,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 12:35:11'),
(55,5,'Điều chỉnh lịch/Đổi thợ',NULL,NULL,'Quản Trị Viên','Dời sang ngày 2026-11-04 lúc 10:00:00. Ghi chú: ','2026-11-02 13:40:22'),
(56,5,'Điều chỉnh lịch/Đổi thợ',NULL,NULL,'Quản Trị Viên','Dời sang ngày 2026-11-04 lúc 10:00:00. Ghi chú: ','2026-11-02 13:42:28'),
(59,25,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-02 15:02:24'),
(60,25,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:02:34'),
(61,25,'Khách hàng hủy lịch','confirmed','cancelled','Khách hàng','Bận việc đột xuất','2026-11-02 15:02:48'),
(62,26,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-02 15:04:40'),
(63,25,'Chuyển trạng thái sang: confirmed','cancelled','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:04:47'),
(64,25,'Khách hàng hủy lịch','confirmed','cancelled','Khách hàng','Bận việc đột xuất','2026-11-02 15:04:59'),
(65,25,'Chuyển trạng thái sang: confirmed','cancelled','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:05:07'),
(66,26,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:05:25'),
(67,26,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:05:27'),
(68,25,'Khách hàng hủy lịch','confirmed','cancelled','Khách hàng','Bận việc đột xuất','2026-11-02 15:05:33'),
(69,26,'Chuyển trạng thái sang: in_progress','in_progress','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:07:00'),
(70,26,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:07:33'),
(71,26,'Chuyển trạng thái sang: completed','completed','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-02 15:08:26'),
(72,2,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao: Dịch vụ rất tốt, thợ cắt rất khéo tay và nhiệt tình!','2026-11-03 08:06:26'),
(73,26,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 4 sao','2026-11-03 08:11:10'),
(74,26,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-03 08:11:14'),
(75,27,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-03 08:17:57'),
(76,28,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-05 02:39:23'),
(77,29,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa','Đặt 3 dịch vụ. Tổng: 550.000 VNĐ','2026-11-05 07:21:33'),
(78,28,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:22:33'),
(79,29,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:23:12'),
(80,29,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:23:17'),
(81,29,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:24:02'),
(82,29,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 4 sao','2026-11-05 07:24:16'),
(83,29,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-05 07:24:21'),
(84,28,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:38:01'),
(85,28,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-05 07:38:02'),
(86,28,'Chuyển trạng thái sang: completed','completed','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-06 07:53:12'),
(87,30,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa','Đặt 2 dịch vụ. Tổng: 250.000 VNĐ','2026-11-09 11:08:52'),
(88,31,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa','Đặt 2 dịch vụ. Tổng: 250.000 VNĐ','2026-11-09 11:33:00'),
(89,32,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa','Đặt 2 dịch vụ. Tổng: 250.000 VNĐ','2026-11-09 11:33:04'),
(92,35,'Khách đặt lịch trực tuyến',NULL,'pending','Quản Trị Viên','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-09 11:56:47'),
(93,27,'Bắt đầu phục vụ khách','pending','in_progress','Minh Nguyễn (Thợ)','Bắt đầu phục vụ khách','2026-11-11 04:42:21'),
(94,27,'Đã hoàn thành ca dịch vụ','in_progress','completed','Minh Nguyễn (Thợ)','Đã hoàn thành ca dịch vụ','2026-11-11 04:42:24'),
(95,35,'Bắt đầu phục vụ khách','pending','in_progress','Minh Nguyễn (Thợ)','Bắt đầu phục vụ khách','2026-11-11 04:42:43'),
(96,35,'Đã hoàn thành ca dịch vụ','in_progress','completed','Minh Nguyễn (Thợ)','Đã hoàn thành ca dịch vụ','2026-11-11 04:42:46'),
(99,35,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:06:33'),
(100,35,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 4 sao','2026-11-12 03:06:44'),
(101,35,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:06:47'),
(102,35,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao: Not bad','2026-11-12 03:06:54'),
(103,35,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:07:06'),
(104,36,'Khách đặt lịch trực tuyến',NULL,'pending','Quản Trị Viên','Đặt 1 dịch vụ. Tổng: 100.000 VNĐ','2026-11-12 03:07:34'),
(105,37,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa.','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-12 03:10:20'),
(106,37,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-12 03:11:22'),
(107,37,'Chuyển trạng thái sang: in_progress','confirmed','in_progress','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-12 03:11:23'),
(108,37,'Chuyển trạng thái sang: completed','in_progress','completed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-12 03:11:25'),
(109,37,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:12:39'),
(110,37,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:13:02'),
(111,37,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-12 03:13:15'),
(112,37,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 3 sao','2026-11-12 03:14:14'),
(121,41,'Khách đặt lịch trực tuyến',NULL,'pending','Quản Trị Viên','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-13 08:18:26'),
(126,44,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-17 04:35:14'),
(127,44,'Khách hàng hủy lịch','pending','cancelled','Khách hàng','Bận việc đột xuất','2026-11-17 04:35:28'),
(128,45,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 3 dịch vụ. Tổng: 610.000 VNĐ','2026-11-17 04:35:55'),
(129,45,'Khách hàng hủy lịch','pending','cancelled','Khách hàng','Bận việc đột xuất','2026-11-17 04:37:06'),
(130,46,'Tạo đơn Walk-in tại quầy',NULL,'confirmed','Quản Trị Viên','Lễ tân tiếp nhận trực tiếp','2026-11-17 04:38:25'),
(131,47,'Tạo đơn Walk-in tại quầy',NULL,'confirmed','Quản Trị Viên','Lễ tân tiếp nhận trực tiếp','2026-11-17 04:38:32'),
(132,46,'Chuyển trạng thái sang: cancelled','confirmed','cancelled','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-17 04:39:34'),
(133,47,'Chuyển trạng thái sang: cancelled','confirmed','cancelled','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-17 04:39:39'),
(134,5,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao','2026-11-17 04:44:44'),
(135,41,'Điều chỉnh lịch/Đổi thợ',NULL,NULL,'Quản Trị Viên','Dời sang ngày 2026-11-18 lúc 19:00:00. Ghi chú: ','2026-11-17 04:53:59'),
(136,41,'Điều chỉnh lịch/Đổi thợ',NULL,NULL,'Quản Trị Viên','Dời sang ngày 2026-11-19 lúc 19:00:00. Ghi chú: Xin dời giờ','2026-11-17 04:54:25'),
(137,41,'Chuyển trạng thái sang: cancelled','pending','cancelled','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-11-17 04:55:16'),
(138,30,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 09/11/2026 lúc 19:30 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-11-17 05:06:51'),
(139,31,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 09/11/2026 lúc 19:30 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-11-17 05:06:51'),
(140,32,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 09/11/2026 lúc 19:30 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-11-17 05:06:51'),
(141,36,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 12/11/2026 lúc 10:50 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-11-17 05:06:51'),
(176,7,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 5 sao: Nice','2026-11-21 09:51:53'),
(177,7,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 3 sao: Okay','2026-11-21 09:55:18'),
(178,7,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 3 sao','2026-11-21 09:57:22'),
(195,55,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-25 15:31:44'),
(196,56,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-25 15:33:51'),
(198,58,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 450.000 VNĐ','2026-11-26 01:36:26'),
(199,55,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 26/11/2026 lúc 11:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-07 11:20:09'),
(200,56,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 26/11/2026 lúc 11:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-07 11:20:09'),
(201,58,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 26/11/2026 lúc 16:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-07 11:20:09'),
(202,59,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 1 dịch vụ. Tổng: 100.000 VNĐ','2026-12-11 07:18:51'),
(203,60,'Khách đặt lịch trực tuyến',NULL,'pending','Trần Trọng Khoa','Đặt 1 dịch vụ. Tổng: 100.000 VNĐ','2026-12-11 07:21:08'),
(204,61,'Khách đặt lịch trực tuyến',NULL,'pending','24 Trần Trọng Khoa','Đặt 1 dịch vụ. Tổng: 100.000 VNĐ','2026-12-11 07:33:34'),
(207,99,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 1 dịch vụ. Tổng: 250.000 VNĐ','2026-12-11 07:58:10'),
(208,100,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 1 dịch vụ. Tổng: 100.000 VNĐ','2026-12-11 07:58:59'),
(209,101,'Khách đặt lịch trực tuyến',NULL,'pending','Võ Thị Ngọc Vân','Đặt 2 dịch vụ. Tổng: 380.000 VNĐ','2026-12-11 08:32:00'),
(210,101,'Khách hàng hủy lịch','pending','cancelled','Khách hàng','Bận việc đột xuất','2026-12-11 08:34:58'),
(211,102,'Khách đặt lịch trực tuyến',NULL,'pending','Võ Thị Ngọc Vân','Đặt 2 dịch vụ. Tổng: 380.000 VNĐ','2026-12-11 08:35:34'),
(212,102,'Khách hàng hủy lịch','pending','cancelled','Khách hàng','Bận việc đột xuất','2026-12-11 08:35:55'),
(213,103,'Khách đặt lịch trực tuyến',NULL,'pending','Võ Thị Ngọc Vân','Đặt 1 dịch vụ. Tổng: 350.000 VNĐ','2026-12-11 08:40:52'),
(214,104,'Khách đặt lịch trực tuyến',NULL,'pending','Vân','Đặt 1 dịch vụ. Tổng: 250.000 VNĐ','2026-12-11 08:57:07'),
(215,104,'Bắt đầu phục vụ khách','pending','in_progress','Vân (Thợ)','Bắt đầu phục vụ khách','2026-12-11 08:59:00'),
(216,104,'Đã hoàn thành ca dịch vụ','in_progress','completed','Vân (Thợ)','Đã hoàn thành ca dịch vụ','2026-12-11 09:00:57'),
(217,104,'Đánh giá dịch vụ','completed','completed','Khách hàng','Chấm 1 sao: nhân viên thao tác chậm, làm đau khách hàng','2026-12-11 09:01:44'),
(218,104,'Đã hoàn thành ca dịch vụ','completed','completed','Vân (Thợ)','Đã hoàn thành ca dịch vụ','2026-12-11 09:02:06'),
(219,59,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 11/12/2026 lúc 17:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-15 02:36:10'),
(220,60,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 11/12/2026 lúc 16:30 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-15 02:36:10'),
(221,61,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 11/12/2026 lúc 17:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-15 02:36:10'),
(222,99,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 12/12/2026 lúc 10:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-15 02:36:10'),
(223,100,'Hệ thống tự động hủy đơn quá hạn','pending','cancelled','Hệ thống tự động','Lịch hẹn vào 12/12/2026 lúc 11:00 đã trôi qua thời gian hẹn mà chưa được duyệt (Expired).','2026-12-15 02:36:10'),
(224,105,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 350.000 VNĐ','2026-12-15 03:06:38'),
(227,105,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-12-15 03:24:13'),
(228,105,'Bắt đầu phục vụ khách','confirmed','in_progress','Minh Nguyễn (Thợ)','Bắt đầu phục vụ khách','2026-12-15 03:39:59'),
(229,105,'Đã hoàn thành ca dịch vụ','in_progress','completed','Minh Nguyễn (Thợ)','Đã hoàn thành ca dịch vụ','2026-12-15 03:40:27'),
(230,120,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 350.000 VNĐ','2026-12-15 04:25:17'),
(231,121,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 350.000 VNĐ','2026-12-15 04:27:40'),
(232,122,'Khách đặt lịch trực tuyến',NULL,'pending','Khoa K10 máy tính Trần Trọng','Đặt 2 dịch vụ. Tổng: 350.000 VNĐ','2026-12-15 04:28:55'),
(233,122,'Chuyển trạng thái sang: confirmed','pending','confirmed','Quản Trị Viên','Cập nhật trạng thái bởi Admin','2026-12-15 04:29:32'),
(234,123,'Khách đặt lịch trực tuyến',NULL,'pending','Nguyễn Thị Nguyệt','Đặt 1 dịch vụ. Tổng: 180.000 VNĐ','2026-12-17 15:12:30');
/*!40000 ALTER TABLE `appointment_logs` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `appointment_services`
--

DROP TABLE IF EXISTS `appointment_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `appointment_services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Giá tại thời điểm đặt',
  `duration` int(11) NOT NULL DEFAULT 0 COMMENT 'Thời lượng tại thời điểm đặt (phút)',
  PRIMARY KEY (`id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `service_id` (`service_id`),
  CONSTRAINT `fk_app_services_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_app_services_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=149 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointment_services`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `appointment_services` WRITE;
/*!40000 ALTER TABLE `appointment_services` DISABLE KEYS */;
INSERT INTO `appointment_services` VALUES
(1,2,1,100000.00,30),
(5,4,1,100000.00,30),
(6,4,2,150000.00,45),
(7,4,3,250000.00,60),
(8,5,1,100000.00,30),
(9,5,2,150000.00,45),
(10,5,3,250000.00,60),
(11,5,7,200000.00,60),
(12,6,8,80000.00,50),
(13,7,8,80000.00,50),
(60,25,1,100000.00,30),
(61,25,6,350000.00,75),
(62,26,1,100000.00,30),
(63,26,6,350000.00,75),
(64,27,1,100000.00,30),
(65,27,6,350000.00,75),
(66,28,1,100000.00,30),
(67,28,6,350000.00,75),
(68,29,1,100000.00,30),
(69,29,2,150000.00,45),
(70,29,5,300000.00,60),
(71,30,1,100000.00,30),
(72,30,2,150000.00,45),
(73,31,1,100000.00,30),
(74,31,2,150000.00,45),
(75,32,1,100000.00,30),
(76,32,2,150000.00,45),
(81,35,1,100000.00,30),
(82,35,6,350000.00,75),
(83,36,1,100000.00,30),
(84,37,1,100000.00,30),
(85,37,6,350000.00,75),
(92,41,1,100000.00,30),
(93,41,6,350000.00,75),
(98,44,1,100000.00,30),
(99,44,6,350000.00,75),
(100,45,1,100000.00,30),
(101,45,6,350000.00,75),
(102,45,11,160000.00,40),
(103,46,1,100000.00,30),
(104,46,3,250000.00,60),
(105,47,1,100000.00,30),
(106,47,3,250000.00,60),
(118,55,1,100000.00,30),
(119,55,6,350000.00,75),
(120,56,1,100000.00,30),
(121,56,6,350000.00,75),
(123,58,1,100000.00,30),
(124,58,6,350000.00,75),
(125,59,1,100000.00,30),
(126,60,1,100000.00,30),
(127,61,1,100000.00,30),
(130,99,3,250000.00,60),
(131,100,1,100000.00,30),
(132,101,2,180000.00,50),
(133,101,7,200000.00,60),
(134,102,2,180000.00,50),
(135,102,7,200000.00,60),
(136,103,6,350000.00,75),
(137,104,3,250000.00,60),
(138,105,1,100000.00,30),
(139,105,3,250000.00,60),
(142,120,1,100000.00,30),
(143,120,3,250000.00,60),
(144,121,1,100000.00,30),
(145,121,3,250000.00,60),
(146,122,1,100000.00,30),
(147,122,3,250000.00,60),
(148,123,2,180000.00,50);
/*!40000 ALTER TABLE `appointment_services` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `appointments`
--

DROP TABLE IF EXISTS `appointments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `appointments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT 'Lien ket tai khoan thanh vien (NULL neu khach vang lai)',
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `service_id` int(11) NOT NULL,
  `total_price` decimal(12,2) DEFAULT 0.00,
  `total_duration` int(11) DEFAULT 0,
  `staff_id` int(11) DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `status` enum('pending','confirmed','in_progress','completed','cancelled') DEFAULT 'pending',
  `note` text DEFAULT NULL,
  `is_walkin` tinyint(1) DEFAULT 0 COMMENT '1: Khách quầy, 0: Khách web',
  `internal_notes` text DEFAULT NULL COMMENT 'Ghi chú kỹ thuật nội bộ (F4.7)',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_appointments_service` (`service_id`),
  KEY `idx_appointments_user` (`user_id`),
  KEY `idx_appointments_staff_datetime` (`staff_id`,`appointment_date`,`appointment_time`),
  KEY `idx_appointments_customer_phone` (`customer_phone`),
  CONSTRAINT `fk_appointments_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_appointments_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_appointments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=124 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appointments`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `appointments` WRITE;
/*!40000 ALTER TABLE `appointments` DISABLE KEYS */;
INSERT INTO `appointments` VALUES
(2,4,'Trần Trọng Khoa','0918964812','trkhoa0901@gmail.com',1,100000.00,30,1,'2026-10-27','00:00:00','completed',NULL,0,NULL,'2026-10-27 11:22:57'),
(4,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,500000.00,135,1,'2026-10-28','10:30:00','completed',NULL,0,NULL,'2026-10-27 14:56:04'),
(5,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,700000.00,195,5,'2026-11-04','10:00:00','completed',NULL,0,NULL,'2026-11-02 18:15:22'),
(6,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',8,80000.00,50,2,'2026-11-03','10:00:00','completed',NULL,0,NULL,'2026-11-02 19:30:56'),
(7,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',8,80000.00,50,1,'2026-11-03','10:00:00','completed',NULL,0,NULL,'2026-11-02 19:31:01'),
(25,NULL,'Khoa K10 máy tính Trần Trọng','0918964811','trkhoa0902@gmail.com',1,450000.00,105,5,'2026-11-03','08:00:00','cancelled',NULL,0,NULL,'2026-11-02 22:02:24'),
(26,NULL,'Khoa K10 máy tính Trần Trọng','0918964811','trkhoa0902@gmail.com',1,450000.00,105,4,'2026-11-03','09:00:00','completed',NULL,0,NULL,'2026-11-02 22:04:40'),
(27,NULL,'Khoa K10 máy tính Trần Trọng','0918964811','trkhoa0902@gmail.com',1,450000.00,105,1,'2026-11-03','18:00:00','completed',NULL,0,NULL,'2026-11-03 15:17:57'),
(28,NULL,'Khoa K10 máy tính Trần Trọng','0918964811','trkhoa0902@gmail.com',1,450000.00,105,1,'2026-11-05','10:30:00','completed',NULL,0,NULL,'2026-11-05 09:39:23'),
(29,NULL,'Trần Trọng Khoa','0918964811','trkhoa0901@gmail.com',1,550000.00,135,1,'2026-11-05','15:00:00','completed',NULL,0,NULL,'2026-11-05 14:21:33'),
(30,NULL,'Trần Trọng Khoa','0918964811','trkhoa0901@gmail.com',1,250000.00,75,2,'2026-11-09','19:30:00','cancelled',NULL,0,NULL,'2026-11-09 18:08:52'),
(31,NULL,'Trần Trọng Khoa','0918964811','trkhoa0901@gmail.com',1,250000.00,75,4,'2026-11-09','19:30:00','cancelled',NULL,0,NULL,'2026-11-09 18:33:00'),
(32,NULL,'Trần Trọng Khoa','0918964811','trkhoa0901@gmail.com',1,250000.00,75,6,'2026-11-09','19:30:00','cancelled',NULL,0,NULL,'2026-11-09 18:33:04'),
(35,NULL,'Quản Trị Viên','0988888888','admin@salonspa.com',1,450000.00,105,1,'2026-11-09','19:30:00','completed',NULL,0,NULL,'2026-11-09 18:56:47'),
(36,NULL,'Quản Trị Viên','0988888888','admin@salonspa.com',1,100000.00,30,3,'2026-11-12','10:50:00','cancelled',NULL,0,NULL,'2026-11-12 10:07:34'),
(37,3,'Trần Trọng Khoa.','0918964813',NULL,1,450000.00,105,4,'2026-11-12','10:50:00','completed',NULL,0,NULL,'2026-11-12 10:10:20'),
(41,NULL,'Quản Trị Viên','0988888888','admin@salonspa.com',1,450000.00,105,2,'2026-11-19','19:00:00','cancelled',NULL,0,NULL,'2026-11-13 15:18:26'),
(44,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,450000.00,105,2,'2026-11-17','14:00:00','cancelled',NULL,0,NULL,'2026-11-17 11:35:14'),
(45,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,610000.00,145,2,'2026-11-17','14:00:00','cancelled',NULL,0,NULL,'2026-11-17 11:35:55'),
(46,4,'Khách Vãng Lai Trực Tiếp','0987654321',NULL,1,350000.00,90,1,'2026-11-17','11:37:00','cancelled','',1,NULL,'2026-11-17 11:38:25'),
(47,4,'Khách Vãng Lai Trực Tiếp','0987654321',NULL,1,350000.00,90,1,'2026-11-17','11:37:00','cancelled','',1,NULL,'2026-11-17 11:38:32'),
(55,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,450000.00,105,2,'2026-11-26','11:00:00','cancelled',NULL,0,NULL,'2026-11-25 22:31:44'),
(56,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,450000.00,105,3,'2026-11-26','11:00:00','cancelled',NULL,0,NULL,'2026-11-25 22:33:51'),
(58,4,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,450000.00,105,1,'2026-11-26','16:00:00','cancelled',NULL,0,NULL,'2026-11-26 08:36:26'),
(59,4,'Khoa K10 máy tính Trần Trọng','0918694812','trkhoa0902@gmail.com',1,100000.00,30,1,'2026-12-11','17:00:00','cancelled',NULL,0,NULL,'2026-12-11 14:18:51'),
(60,36,'Trần Trọng Khoa','0901112299',NULL,1,100000.00,30,6,'2026-12-11','16:30:00','cancelled',NULL,0,NULL,'2026-12-11 14:21:08'),
(61,NULL,'24 Trần Trọng Khoa','0918964811','trkhoa0901@gmail.com',1,100000.00,30,5,'2026-12-11','17:00:00','cancelled',NULL,0,NULL,'2026-12-11 14:33:34'),
(99,4,'Khoa K10 máy tính Trần Trọng','0918694812','trkhoa0902@gmail.com',3,250000.00,60,1,'2026-12-12','10:00:00','cancelled',NULL,0,NULL,'2026-12-11 14:58:10'),
(100,4,'Khoa K10 máy tính Trần Trọng','0918694812','trkhoa0902@gmail.com',1,100000.00,30,1,'2026-12-12','11:00:00','cancelled',NULL,0,NULL,'2026-12-11 14:58:59'),
(101,37,'Võ Thị Ngọc Vân','0972166901',NULL,2,380000.00,110,2,'2026-12-12','13:30:00','cancelled',NULL,0,NULL,'2026-12-11 15:32:00'),
(102,37,'Võ Thị Ngọc Vân','0972166901',NULL,2,380000.00,110,2,'2026-12-12','15:00:00','cancelled',NULL,0,NULL,'2026-12-11 15:35:34'),
(103,37,'Võ Thị Ngọc Vân','0972166901',NULL,6,350000.00,75,2,'2026-12-17','15:00:00','pending',NULL,0,NULL,'2026-12-11 15:40:52'),
(104,37,'Vân','0972166901',NULL,3,250000.00,60,13,'2026-12-12','15:00:00','completed',NULL,0,NULL,'2026-12-11 15:57:07'),
(105,4,'Khoa K10 máy tính Trần Trọng','0918694812','trkhoa0902@gmail.com',1,350000.00,90,1,'2026-12-16','10:00:00','completed',NULL,0,NULL,'2026-12-15 10:06:38'),
(120,NULL,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,350000.00,90,1,'2026-12-17','10:00:00','pending',NULL,0,NULL,'2026-12-15 11:25:17'),
(121,NULL,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,350000.00,90,1,'2026-12-18','10:00:00','pending',NULL,0,NULL,'2026-12-15 11:27:40'),
(122,NULL,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com',1,350000.00,90,1,'2026-12-19','10:00:00','confirmed',NULL,0,NULL,'2026-12-15 11:28:55'),
(123,39,'Nguyễn Thị Nguyệt','0917907896','67nguyennguyet@gmail.com',2,180000.00,50,4,'2026-12-18','16:30:00','pending','Bị viêm da cơ địa, sau tai hay đóng vẫy.',0,NULL,'2026-12-17 22:12:30');
/*!40000 ALTER TABLE `appointments` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT 'Tên danh mục nhóm dịch vụ',
  `description` text DEFAULT NULL COMMENT 'Mô tả nhóm dịch vụ',
  `icon` varchar(50) DEFAULT '✨' COMMENT 'Icon hiển thị (Emoji hoặc FontAwesome)',
  `status` tinyint(1) DEFAULT 1 COMMENT '1: Hoạt động, 0: Tạm ẩn',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES
(1,'Cắt & Tạo Kiểu Tóc','Các dịch vụ cắt tóc nam, nữ, trẻ em và tạo kiểu chuyên nghiệp.','✂️',1,'2026-10-27 04:36:47'),
(2,'Gội Đầu & Dưỡng Sinh','Quy trình gội đầu thư giãn, massage cổ vai gáy và chăm sóc da đầu.','🧴',1,'2026-10-27 04:36:47'),
(3,'Chăm Sóc Da & Spa','Thư giãn cơ thể, chăm sóc da mặt chuyên sâu bằng thảo dược.','💆‍♀️',1,'2026-10-27 04:36:47'),
(4,'Uốn, Duỗi & Nhuộm Màu','Dịch vụ tạo màu, uốn xoăn và phục hồi cấu trúc tóc cao cấp.','💇',1,'2026-10-27 04:36:47'),
(6,'Chăm Sóc Móng (Nails)','Dịch vụ làm móng nghệ thuật.','💅',1,'2026-11-16 12:13:52');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `customer_blacklist`
--

DROP TABLE IF EXISTS `customer_blacklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_blacklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `created_by` varchar(100) DEFAULT 'Admin',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone` (`phone`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `customer_blacklist`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `customer_blacklist` WRITE;
/*!40000 ALTER TABLE `customer_blacklist` DISABLE KEYS */;
/*!40000 ALTER TABLE `customer_blacklist` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `demo_payments`
--

DROP TABLE IF EXISTS `demo_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `demo_payments` (
  `appointment_id` int(11) NOT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` enum('pending','paid') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `paid_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`appointment_id`),
  UNIQUE KEY `uq_demo_payments_token_hash` (`token_hash`),
  CONSTRAINT `fk_demo_payments_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `demo_payments`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `demo_payments` WRITE;
/*!40000 ALTER TABLE `demo_payments` DISABLE KEYS */;
INSERT INTO `demo_payments` VALUES
(30,'856cd6b6c0286a45982b439c2c18812f82e46dbe26e1b971687082fdcb671dee','pending','2026-11-09 11:08:52',NULL),
(31,'5bb659cf7b0343821cad3796aad4afa9b32971dd3ed5a9029a9c88007e149886','pending','2026-11-09 11:33:00',NULL),
(32,'5b18cea2f778132ffb45de278e2de121a57be95b0a13a7e60151af76a386fa59','pending','2026-11-09 11:33:04',NULL),
(35,'ae646abe2381596a3336ac89c4e7ab36bd86275f1dbd00bf46f04aaefae320be','pending','2026-11-09 11:56:47',NULL),
(36,'7c4c33888a9351eadedad00dd3d8cc2ccbc2c9e3a086e124412806a0e993e80f','paid','2026-11-12 03:07:34','2026-11-12 03:07:40'),
(37,'14f55894d42e2d96896d7dda20739b9430ee85d43dcebfe0df012abfe6d5d45b','pending','2026-11-12 03:10:20',NULL),
(41,'e5e5df33304c936ac865698faf50ff7896a1fef5d187d628f8ba1670243ec47a','paid','2026-11-13 08:18:26','2026-11-13 08:18:37'),
(44,'67f506ebe7363c5936f5951c9c050e58211f0e91c4b91ec9e25e6e6314b14c4f','pending','2026-11-17 04:35:14',NULL),
(45,'d6042cc237e83700bafd5b071877eb874d50a06b2b71864aaf39e4a0f7f0ccb6','pending','2026-11-17 04:35:55',NULL),
(55,'c251e63d845586379e8abc7ee555e960deeb804f416cf00af31a195f8a390b8b','pending','2026-11-25 15:31:44',NULL),
(56,'20732770c2684eda06a261560c016a525573464af89e8a5a6658fb77958637a5','pending','2026-11-25 15:33:51',NULL),
(58,'3ff892e0eaefa6a174678012062f6995ee8176f3fb2118e377af8001a41d02db','paid','2026-11-26 01:36:26','2026-11-26 01:36:28'),
(59,'2508b6f88046e44cbf660e2e3a83e4daf3d743bb320f69a573257cdc83f90008','pending','2026-12-11 07:18:51',NULL),
(60,'53608d9f71d86b9f1554abadc9c3c681ca11ba2742cb3accfd316f364d69ef87','pending','2026-12-11 07:21:08',NULL),
(61,'589f0adbbe2af179291f1db40f344fd6ab0c8f3f58790be9d3998ea978960da7','pending','2026-12-11 07:33:34',NULL),
(99,'f60c31ac810d788e973fc98738b928a8c91a59d3b63e3770ff6f39fbc30718d3','pending','2026-12-11 07:58:10',NULL),
(100,'b0547b9c0938df5d67642ae78cc0c30279a7adf7ef2295d74ddeeb6295e32e62','pending','2026-12-11 07:58:59',NULL),
(101,'e2141101fc7a0dd882b6ce5644f26b0f96fb8e8ab6f3493713f5af52c1d3dc64','paid','2026-12-11 08:32:00','2026-12-11 08:32:25'),
(102,'8aee0d103722fa03971adb138204d66765403dd61d9b04652615172cf759211d','pending','2026-12-11 08:35:34',NULL),
(103,'e923008613005c8df723c11cf782607864c1a381915460cb574cb683c3f41a2e','pending','2026-12-11 08:40:52',NULL),
(104,'18dd10b096be55612d820207fa3aa49c10b46415465a8f23a14b4081379bff96','pending','2026-12-11 08:57:07',NULL),
(105,'b028b82cd23781bd30550f7c5863f3a876eef84570b37e497bc3c0a8087a8178','pending','2026-12-15 03:06:38',NULL),
(120,'96cc1b1b4df92fd484ab3b527979ede1fdf4dbaefc997659299d1c434650f30d','pending','2026-12-15 04:25:17',NULL),
(121,'2907cc988ce5ea01389d64a6858089a2f678b182f5aee0f00b70ae7a29209ade','pending','2026-12-15 04:27:40',NULL),
(122,'2f614361c668b1999f0d2976aa38bd79aa3235193ae2ab2d31deb13193dff476','pending','2026-12-15 04:28:55',NULL),
(123,'7be07ee9f68cec6444e371d8b55059af11252aa42dbb5a9b866f009de4fdf006','paid','2026-12-17 15:12:30','2026-12-17 15:12:57');
/*!40000 ALTER TABLE `demo_payments` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `rating` tinyint(1) NOT NULL DEFAULT 5 COMMENT 'Chấm điểm từ 1 đến 5 sao',
  `comment` text DEFAULT NULL COMMENT 'Cảm nhận & phản hồi của khách hàng',
  `status` enum('pending','approved','hidden') DEFAULT 'approved' COMMENT 'Trạng thái kiểm duyệt của Admin',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_reviews_appointment` (`appointment_id`),
  KEY `appointment_id` (`appointment_id`),
  KEY `staff_id` (`staff_id`),
  CONSTRAINT `fk_reviews_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviews`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
INSERT INTO `reviews` VALUES
(2,6,'Khoa K10 máy tính Trần Trọng','0918964812',2,5,'Thanks','approved','2026-11-02 12:35:31'),
(3,7,'Khoa K10 máy tính Trần Trọng','0918964812',1,3,NULL,'approved','2026-11-02 12:35:49'),
(4,26,'Khoa K10 máy tính Trần Trọng','0918964811',4,5,NULL,'approved','2026-11-03 08:00:09'),
(5,2,'Trần Trọng Khoa','0918964812',1,5,'Dịch vụ rất tốt, thợ cắt rất khéo tay và nhiệt tình!','approved','2026-11-03 08:06:26'),
(6,29,'Trần Trọng Khoa','0918964811',1,5,NULL,'approved','2026-11-05 07:24:16'),
(7,35,'Quản Trị Viên','0988888888',1,5,NULL,'approved','2026-11-12 03:06:33'),
(8,37,'Trần Trọng Khoa.','0918964813',4,3,NULL,'approved','2026-11-12 03:12:39'),
(9,5,'Khoa K10 máy tính Trần Trọng','0918964812',5,5,NULL,'approved','2026-11-17 04:44:44'),
(12,104,'Vân','0972166901',13,1,'nhân viên thao tác chậm, làm đau khách hàng','approved','2026-12-11 09:01:44');
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `services`
--

DROP TABLE IF EXISTS `services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `duration` int(11) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `is_featured` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_services_category` (`category_id`),
  CONSTRAINT `fk_services_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `services`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `services` WRITE;
/*!40000 ALTER TABLE `services` DISABLE KEYS */;
INSERT INTO `services` VALUES
(1,1,'Cắt tóc','Cắt và tạo kiểu tóc phù hợp với khuôn mặt và phong cách của khách hàng.',100000.00,30,NULL,1,0,'2026-10-14 19:38:52'),
(2,2,'Gội đầu dưỡng sinh','Gội đầu kết hợp massage và chăm sóc da đầu giúp thư giãn và giảm căng thẳng.',180000.00,50,NULL,1,0,'2026-10-14 19:38:52'),
(3,3,'Chăm sóc da','Làm sạch và chăm sóc da với quy trình phù hợp với nhu cầu của khách hàng.',250000.00,60,NULL,1,0,'2026-10-14 19:38:52'),
(4,4,'Nhuộm tóc','Tạo màu tóc theo phong cách và mong muốn của khách hàng.',500000.00,120,NULL,1,0,'2026-10-14 19:38:52'),
(5,3,'Massage thư giãn','Dịch vụ massage giúp thư giãn cơ thể và giảm căng thẳng.',300000.00,60,NULL,1,0,'2026-10-14 19:38:52'),
(6,1,'Chăm sóc tóc','Phục hồi và chăm sóc tóc hư tổn, giúp tóc khỏe và mềm mại hơn.',350000.00,75,NULL,1,0,'2026-10-14 19:38:52'),
(7,2,'Phục hồi tóc Keratin',NULL,200000.00,60,NULL,1,0,'2026-10-16 16:57:05'),
(8,4,'Tẩy tóc + Nhuộm màu khói / pastel',NULL,80000.00,50,NULL,1,0,'2026-11-02 19:25:53'),
(11,1,'Cắt Tóc A',NULL,160000.00,40,NULL,1,0,'2026-11-05 14:26:15');
/*!40000 ALTER TABLE `services` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `staff`
--

DROP TABLE IF EXISTS `staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `staff` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `experience` int(11) DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `staff` WRITE;
/*!40000 ALTER TABLE `staff` DISABLE KEYS */;
INSERT INTO `staff` VALUES
(1,'Minh Nguyễn','0901234567','minh.nguyen@example.com','Thợ cắt tóc',4,1,'2026-10-14 20:06:08'),
(2,'Lan Trần','0912345678','lan.tran@example.com','Chuyên viên Spa',4,1,'2026-10-14 20:06:08'),
(3,'Hoàng Phạm','0923456789','hoang.pham@example.com','Kỹ thuật viên',3,1,'2026-10-14 20:06:08'),
(4,'Thảo Nguyễn','0934567890','thao.nguyen@example.com','Chuyên viên Spa',4,1,'2026-10-14 20:06:08'),
(5,'Khoa K10 máy tính Trần Trọng','0918964812','trkhoa0902@gmail.com','Kỹ thuật viên massage',3,1,'2026-11-02 20:42:17'),
(6,'Khoa máy tính Trần Trọng','0918964811','trkhoa0902@gmail.com','Test',4,1,'2026-11-05 14:27:02'),
(10,'Nguyễn Văn Lan','0981112233','test@gmail.com','Chuyên viên tóc',3,1,'2026-11-17 15:29:43'),
(13,'Vân','0972166902',NULL,'Chuyên viên Spa',2,1,'2026-12-11 15:53:38');
/*!40000 ALTER TABLE `staff` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `group_name` varchar(50) DEFAULT 'general',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES
('cancel_limit_hours','2','Số tiếng tối thiểu cho phép tự hủy lịch trước giờ hẹn','rules','2026-11-21 11:18:15'),
('close_time','21:00','Giờ đóng cửa salon hằng ngày','operating','2026-11-21 11:18:14'),
('closed_days','Sunday','Ngày nghỉ cố định trong tuần (none hoặc Sunday/Monday...)','operating','2026-11-21 11:18:15'),
('holiday_dates','','Danh sách ngày nghỉ lễ/đột xuất (YYYY-MM-DD cách nhau dấu phẩy)','operating','2026-11-21 11:18:15'),
('max_booking_advance_days','7','Số ngày tối đa cho phép khách đặt lịch trước (ngày)','rules','2026-11-21 11:18:15'),
('min_booking_advance_hours','2','Thời gian đặt trước tối thiểu trước giờ hẹn (giờ)','rules','2026-11-21 11:18:15'),
('open_time','09:00','Giờ mở cửa đón khách hằng ngày','operating','2026-11-21 11:18:15'),
('salon_address','F234 Đường Vó Thị Sáu, Phường 1, Quận 1, TP. Trấn Biên','Địa chỉ cơ sở chính','branding','2026-11-21 11:18:15'),
('salon_banner','','Đường dẫn ảnh Banner trang chủ','branding','2026-11-17 06:33:27'),
('salon_email','salon@example.com','Email liên hệ của salon','branding','2026-11-21 11:18:15'),
('salon_facebook','https://facebook.com/beautysalonvip','Link Fanpage Facebook','branding','2026-11-21 11:18:15'),
('salon_google_maps','https://maps.google.com','Link hoặc mã nhúng bản đồ Google Maps','branding','2026-11-21 11:18:15'),
('salon_hotline','0918964811','Số Hotline liên hệ chính','branding','2026-11-21 11:18:15'),
('salon_logo','uploads/branding/logo_1794462217.png','Đường dẫn ảnh Logo thương hiệu','branding','2026-11-21 11:09:04'),
('salon_name','Luna Beauty & Spa','Tên thương hiệu salon','branding','2026-12-07 11:16:59'),
('salon_slogan','Tôn Vinh Vẻ Đẹp Tự Nhiên & Rạng Rỡ Của Bạn','Khẩu hiệu / Slogan thương hiệu','branding','2026-11-21 11:18:15'),
('salon_zalo','https://zalo.me/0918964811','Link hoặc SĐT Zalo','branding','2026-11-21 11:18:15'),
('slot_duration','30','Thời lượng bước nhảy khung giờ hẹn (phút)','operating','2026-11-21 11:09:04');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `passcode_vault` varchar(255) DEFAULT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `role` enum('admin','manager','receptionist','staff','customer') NOT NULL DEFAULT 'customer',
  `staff_id` int(11) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `password_encrypted` text DEFAULT NULL COMMENT 'AES-256-CBC encrypted plaintext password for admin PIN reveal',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `fk_users_staff` (`staff_id`),
  KEY `idx_users_phone` (`phone`),
  CONSTRAINT `fk_users_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=40 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'admin','$2y$12$GdY9soVO4YTz0OxbA7kxV.S8.Oh15Q9iZJ7rMp7v7oYKVcouqFrbC',NULL,'Quản Trị Viên','admin@salonspa.com','0988888888',NULL,'admin',NULL,1,'2026-10-15 18:51:36',NULL),
(2,'staff','$2y$12$GdY9soVO4YTz0OxbA7kxV.S8.Oh15Q9iZJ7rMp7v7oYKVcouqFrbC',NULL,'Minh Nguyễn','minh.nguyen@example.com','0901234567',NULL,'staff',1,1,'2026-10-15 18:51:36',NULL),
(3,'KhoaDJ2002','$2y$12$bPBQdRNqi.f8LSCb5eOrLev9lzdvAdu2ClPJryn2AMTDg4zhU7fzK',NULL,'Trần Trọng Khoa.',NULL,'0918964813','uploads/avatars/avatar_3_1794373762.png','customer',NULL,1,'2026-11-03 16:10:19',NULL),
(4,'KhoaPC','$2y$12$h8EORQiZ/wqWcUC40Z2WguN6Uw4mXUh.wOkJ4fCNVNUDUgnqjJgV.',NULL,'Khoa K10 máy tính Trần Trọng','trkhoa0902@gmail.com','0918694812',NULL,'customer',NULL,1,'2026-11-03 16:12:13',NULL),
(5,'KhoaDJ2001','$2y$12$UIEjR8jRFozt.xz.Zx9qWuyEmutji9vn8yzwdNfwvkUTZdiJCYM0K',NULL,'Trần Trọng Khoa','trkhoa0901@gmail.com','0918964811',NULL,'staff',NULL,1,'2026-11-04 11:11:51',NULL),
(6,'KhoaDJ2003','$2y$12$.as2Cq9G.SyURrHNlWfO0uRmG6keNGjlq1qN6T4XUrCAihXAZ6JPe',NULL,'Nguyễn Văn An',NULL,'0918964814',NULL,'customer',NULL,1,'2026-11-10 16:16:49',NULL),
(9,'KhoaDJ2004','$2y$12$2VPpMnGouGsMd4x7bWn0SueMOJfTJucbkK9f40h1fWXxLM9Bl08aG',NULL,'Nguyễn Ví An',NULL,'0918964817',NULL,'customer',NULL,1,'2026-11-11 13:17:50',NULL),
(10,'letan','$2y$12$MFds42kIMCXspswVnMIxOONP.obk6JwXAUb4Gh/arXMW.opAH9n8m',NULL,'Linh Nguyễn (Lễ Tân)','letan@salonspa.com','0909111222',NULL,'receptionist',NULL,1,'2026-11-13 12:50:43',NULL),
(11,'lan','$2y$12$vEgw3mghGyQjgDbWuQ3YCufWhwpnUTmB4tCuSh.TQASdbeaV2N4aW',NULL,'Lan Trần','lan@salon.com','0912345678',NULL,'staff',2,1,'2026-11-13 13:20:12',NULL),
(12,'hoang','$2y$12$vEgw3mghGyQjgDbWuQ3YCufWhwpnUTmB4tCuSh.TQASdbeaV2N4aW',NULL,'Hoàng Phạm','hoang@salon.com','0923456789',NULL,'staff',3,1,'2026-11-13 13:20:12',NULL),
(13,'thao','$2y$12$vEgw3mghGyQjgDbWuQ3YCufWhwpnUTmB4tCuSh.TQASdbeaV2N4aW',NULL,'Thảo Nguyễn','thao@salon.com','0934567890',NULL,'staff',4,1,'2026-11-13 13:20:12',NULL),
(14,'khoa5','$2y$12$KpuTw2kHLf0ygI.S3KGyGuIo3r3BysqsJN28BxKzhpfkJjS9JsomW',NULL,'Khoa K10 máy tính Trần Trọng','khoa5@salon.com',NULL,NULL,'staff',5,1,'2026-11-13 13:20:12',NULL),
(15,'NguyenVanLan','$2y$12$A.txxN9oqZMnr1r5gB79vOkikt66U5lJlW/umOTpcoDZrpAb7zy0y',NULL,'Nguyễn Văn Lan','test@gmail.com','0981112233',NULL,'staff',10,1,'2026-11-17 15:29:43',NULL),
(36,'KhoaDJ','$2y$12$vpltvR3MklmirIIz0eYnxe.DdVxr6adFlYCD79kaEy4xBvLygduHa',NULL,'Trần Trọng Khoa.',NULL,'0901112299',NULL,'customer',NULL,1,'2026-12-11 14:21:59',NULL),
(37,'Vân','$2y$12$I116fuE16uoKaoXLrjAOd.W0JuV98JpDB10KU9F25Ke4QXascvAUC',NULL,'Võ Thị Ngọc Vân',NULL,'0972166901',NULL,'customer',NULL,1,'2026-12-11 15:29:58',NULL),
(38,'van123','$2y$12$dg8Lefmct0QjCL1hH1NVP.WsJceb.6u30fj9Afx8.IJIuRMnty36S',NULL,'Vân',NULL,'0972166902',NULL,'staff',13,1,'2026-12-11 15:53:38',NULL),
(39,'nguyennguyet','$2y$12$GL1ihE1zFMwIAgZ65K1hYupzq1iM4Rju3wRjiBHhUvGIyUzYAMLA.',NULL,'Nguyễn Thị Nguyệt','67nguyennguyet@gmail.com','0917907896',NULL,'customer',NULL,1,'2026-12-17 22:07:11',NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `work_shifts`
--

DROP TABLE IF EXISTS `work_shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `work_shifts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `work_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `confirmed_at` datetime DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_work_shifts_staff` (`staff_id`),
  CONSTRAINT `fk_work_shifts_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `work_shifts`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `work_shifts` WRITE;
/*!40000 ALTER TABLE `work_shifts` DISABLE KEYS */;
INSERT INTO `work_shifts` VALUES
(4,1,'2026-12-15','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(5,1,'2026-12-16','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(6,1,'2026-12-17','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(7,1,'2026-12-18','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(8,1,'2026-12-19','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(9,1,'2026-12-21','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(10,1,'2026-12-22','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(11,1,'2026-12-23','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(12,1,'2026-12-24','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(13,1,'2026-12-25','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(14,1,'2026-12-26','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(15,1,'2026-12-28','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(16,1,'2026-12-29','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(17,1,'2026-12-30','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)'),
(18,1,'2026-12-31','08:00:00','20:00:00',1,NULL,'Ca cả ngày (08:00 - 20:00)');
/*!40000 ALTER TABLE `work_shifts` ENABLE KEYS */;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Dumping events for database 'salon_spa'
--

--
-- Dumping routines for database 'salon_spa'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_get_dashboard_stats` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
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
END
;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_update_appointment_status` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_uca1400_ai_ci */ ;
DELIMITER ;;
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
END
;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-12-19 14:02:11
