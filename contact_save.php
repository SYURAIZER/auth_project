<?php
require 'db.php';
header('Content-Type: application/json');

$user_id = (int)($_POST['user_id'] ?? 0);
$login   = trim($_POST['login'] ?? '');
$email   = trim($_POST['email'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($user_id <= 0 || $message === '') {
    echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO unblock_requests (user_id, user_login, user_email, message)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $login, $email, $message]);

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}