<?php
require_once __DIR__ . '/../config/db.php';

$count = $pdo->query('SELECT COUNT(*) FROM work_shifts')->fetchColumn();
echo "Work shifts count: $count\n";

if ($count > 0) {
    $rows = $pdo->query('SELECT ws.*, s.full_name FROM work_shifts ws JOIN staff s ON ws.staff_id = s.id LIMIT 5')->fetchAll();
    print_r($rows);
}
