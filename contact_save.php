<?php
session_start();
require 'db.php';
header('Content-Type: application/json');

$user_id = (int)($_POST['user_id'] ?? 0);
$message = trim($_POST['message'] ?? '');

if ($user_id <= 0 || $message === '') {
    echo json_encode(['success' => false, 'error' => 'Некорректные данные']);
    exit;
}

// Антиспам: не чаще 1 заявки в 60 секунд
if (isset($_SESSION['last_contact_time']) && time() - $_SESSION['last_contact_time'] < 60) {
    echo json_encode(['success' => false, 'error' => 'Подождите минуту перед повторной отправкой']);
    exit;
}

try {
    // ✅ Проверяем, что юзер существует И реально заблокирован
    $stmt = $pdo->prepare("SELECT login, email, blocked FROM user WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!$user) {
        echo json_encode(['success' => false, 'error' => 'Пользователь не найден']);
        exit;
    }
    if ($user['blocked'] !== 'blocked') {
        echo json_encode(['success' => false, 'error' => 'Этот аккаунт не заблокирован']);
        exit;
    }

    // ✅ Защита от дублей: одна открытая заявка на юзера
    $stmt = $pdo->prepare("SELECT id FROM unblock_requests WHERE user_id = ? AND status = 'new'");
    $stmt->execute([$user_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'У вас уже есть открытая заявка. Дождитесь ответа.']);
        exit;
    }

    // ✅ login и email берём ИЗ БД — подделать нельзя
    $stmt = $pdo->prepare("
        INSERT INTO unblock_requests (user_id, user_login, user_email, message)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $user['login'], $user['email'], $message]);

    $_SESSION['last_contact_time'] = time();
    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Ошибка сервера']);
}