<?php
session_start();
require '../db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Доступ запрещен']);
    exit;
}
header('Content-Type: application/json');

// 1. Замер скорости БД
$db_start = microtime(true);
$pdo->query("SELECT 1");
$db_time = round((microtime(true) - $db_start) * 1000, 2); // в миллисекундах

// 2. Замер скорости ответа сайта (через cURL)
$site_url = 'http://localhost:8000/login.php'; // Твой сайт
$ch = curl_init($site_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 3);
$site_start = microtime(true);
curl_exec($ch);
$site_time = round((microtime(true) - $site_start) * 1000, 2); // в миллисекундах

// 3. Получаем данные от Python
$output = shell_exec('python3 ../sys_monitor.py 2>&1');
$data = json_decode($output, true);

if ($data && $data['status'] === 'success') {
    // Добавляем скорости
    $data['db_speed'] = $db_time;
    $data['site_speed'] = $site_time;

    // Пересчет вместимости (поиск узкого места)
    $ram_users = intval(($data['ram']['free'] * 1024) / 50); // 50 МБ на юзера
    $cpu_users = $data['cpu']['cores_log'] * 10;             // 10 юзеров на ядро
    $disk_users = intval(($data['disk']['free'] * 1024) / 5); // 5 МБ на юзера

    $data['capacity_details'] = [
        'ram' => $ram_users,
        'cpu' => $cpu_users,
        'disk' => $disk_users,
        'total' => min($ram_users, $cpu_users, $disk_users) // Берем минимум
    ];
    $data['max_users'] = $data['capacity_details']['total'];
}

echo json_encode($data);