
<?php
$host = '127.0.0.1';
$port = '3301';
$dbname = 'salon_spa';
$username = 'root';
$password = '1234'; // Thay bằng mật khẩu MariaDB nếu có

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

    echo "Ket noi MariaDB thanh cong!";
    echo "<br>Database: " . htmlspecialchars($dbname);
} catch (PDOException $e) {
    http_response_code(500);
    echo "Ket noi that bai. Hay kiem tra cau hinh MariaDB.";
    error_log($e->getMessage());
}
?>