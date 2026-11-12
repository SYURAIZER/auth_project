<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$is_sysadmin = ($_SESSION['role'] === 'sysadmin');
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['login']);
    $email    = trim($_POST['email']);
    $password = $_POST['password'];
    $role     = $_POST['role'] ?? 'guest';
    $status   = $_POST['blocked'] ?? 'active';

    if (!$is_sysadmin) $role = 'user'; // Админ не может назначать роли

    if ($login === '' || $email === '' || $password === '') {
        $message = "Заполните все обязательные поля.";
        $message_type = 'error';
    } else {
        try {
            $check = $pdo->prepare("SELECT id FROM user WHERE login = ? OR email = ?");
            $check->execute([$login, $email]);
            if ($check->fetch()) {
                $message = "❌ Логин или email уже заняты.";
                $message_type = 'error';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    INSERT INTO user (login, password, email, role, blocked, agreement_accepted)
                    VALUES (?, ?, ?, ?, ?, 'Создан администратором')
                ");
                $stmt->execute([$login, $hashed, $email, $role, $status]);
                $message = "✅ Пользователь «" . $login . "» создан!";
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            $message = "Ошибка БД: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Создание пользователя</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container" style="max-width: 560px;">
        <h2>➕ Создать пользователя</h2>
        <p class="subtitle">Добавить нового пользователя в систему</p>

        <?php if ($message): ?>
            <div class="message <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Логин *</label>
                <input type="text" name="login" required>
            </div>

            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" required>
            </div>

            <div class="form-group">
                <label>Пароль *</label>
                <input type="password" name="password" required>
            </div>

            <div class="form-group">
                <label>Роль</label>
                <select name="role" <?= !$is_sysadmin ? 'disabled' : '' ?>>
                    <option value="guest">👋 Гость</option>
                    <option value="user">👤 Пользователь</option>
                    <option value="admin">⚙️ Администратор</option>
                    <option value="sysadmin">🔥 Системный администратор</option>
                </select>
                <?php if (!$is_sysadmin): ?>
                    <input type="hidden" name="role" value="user">
                    <small style="color:#94a3b8;">Только сисадмин может назначать роли.</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label>Статус</label>
                <select name="blocked">
                    <option value="active">✅ Активен</option>
                    <option value="blocked">🚫 Заблокирован</option>
                </select>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="admin.php" class="btn" style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
                <button type="submit" class="btn">Создать</button>
            </div>
        </form>
    </div>
</body>
</html>