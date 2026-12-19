
<?php
require __DIR__ . '/db.php';

try {
    $stmt = $pdo->query(
        "SELECT id, name, description, price, duration
         FROM services
         WHERE status = 1
         ORDER BY id ASC"
    );

    $services = $stmt->fetchAll();

    echo '<h1>Danh sách dịch vụ</h1>';

    if (count($services) === 0) {
        echo '<p>Chua co dich vu nao trong database.</p>';
    } else {
        echo '<table border="1" cellpadding="8">';
        echo '<tr>
                <th>ID</th>
                <th>Ten dich vu</th>
                <th>Gia</th>
                <th>Thoi luong (phut)</th>
              </tr>';

        foreach ($services as $service) {
            echo '<tr>';
            echo '<td>' . (int)$service['id'] . '</td>';
            echo '<td>' . htmlspecialchars($service['name']) . '</td>';
            echo '<td>' . number_format((float)$service['price'], 0, ',', '.') . ' VND</td>';
            echo '<td>' . (int)$service['duration'] . '</td>';
            echo '</tr>';
        }

        echo '</table>';
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo 'Khong the doc danh sach dich vu.';
}
?>