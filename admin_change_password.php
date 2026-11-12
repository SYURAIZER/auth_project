<?php
session_start();
require 'db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    echo json_encode(['success' => false, 'error' => 'Нет доступа']);
    exit;
}

$user_id  = (int)($_POST['user_id'] ?? 0);
$password = $_POST['password'] ?? '';

if ($user_id <= 0 || strlen($password) < 6) {
    echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
    exit;
}

try {
    // Проверяем, что не пытаемся менять пароль сисадмина обычным админом
    $stmt = $pdo->prepare("SELECT role FROM user WHERE id = ?");
    $stmt->execute([$user_id]);
    $target = $stmt->fetch();

    if (!$target) {
        echo json_encode(['success' => false, 'error' => 'Пользователь не найден']);
        exit;
    }

    if ($target['role'] === 'sysadmin' && $_SESSION['role'] !== 'sysadmin') {
        echo json_encode(['success' => false, 'error' => 'Только сисадмин может менять пароль другого сисадмина']);
        exit;
    }

    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE user SET password = ?, failed_attempts = 0 WHERE id = ?");
    $stmt->execute([$hashed, $user_id]);

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}