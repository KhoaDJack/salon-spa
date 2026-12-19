<?php
// Thiết lập múi giờ chuẩn Việt Nam (UTC+7) cho toàn bộ hệ thống
date_default_timezone_set('Asia/Ho_Chi_Minh');

$host = '127.0.0.1';
$port = '3301';
$dbname = 'salon_spa';
$username = 'root';
$password = '1234';

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Khong the ket noi co so du lieu.');
}

/**
 * Lấy toàn bộ cấu hình hệ thống từ bảng system_settings (M8 - F8.1, F8.2, F8.3)
 */
if (!function_exists('get_system_settings')) {
    function get_system_settings(PDO $pdo): array {
        static $cached_settings = null;
        if ($cached_settings !== null) {
            return $cached_settings;
        }
        try {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
            $cached_settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $cached_settings = [];
        }
        return $cached_settings;
    }
}

/**
 * Lấy một giá trị cấu hình cụ thể theo key
 */
if (!function_exists('get_setting')) {
    function get_setting(PDO $pdo, string $key, string $default = ''): string {
        $all = get_system_settings($pdo);
        return $all[$key] ?? $default;
    }
}

/**
 * Lấy tên thương hiệu salon/spa dùng chung toàn hệ thống
 */
if (!function_exists('get_salon_name')) {
    function get_salon_name(PDO $pdo): string {
        return get_setting($pdo, 'salon_name', 'Luna Beauty & Spa');
    }
}

