<?php
session_start();
require 'db.php';

// === ЗАЩИТА ===
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$is_sysadmin = ($_SESSION['role'] === 'sysadmin');
$message = '';
$message_type = '';

$user_id = (int)($_GET['id'] ?? 0);
if ($user_id <= 0) {
    header("Location: admin.php");
    exit;
}

// === СОХРАНЕНИЕ ИЗМЕНЕНИЙ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_login = trim($_POST['login']);
    $new_email = trim($_POST['email']);
    $new_role  = $_POST['role'] ?? 'guest';
    $new_status = $_POST['blocked'] ?? 'active';
    $new_password = $_POST['password'] ?? '';

    try {
        // Проверяем, что новый логин/email не заняты другими
        $check = $pdo->prepare("SELECT id FROM user WHERE (login = ? OR email = ?) AND id != ?");
        $check->execute([$new_login, $new_email, $user_id]);
        if ($check->fetch()) {
            $message = "❌ Логин или email уже заняты другим пользователем.";
            $message_type = 'error';
        } else {
            // Роль может менять только sysadmin
            if (!$is_sysadmin) {
                $stmt = $pdo->prepare("SELECT role FROM user WHERE id = ?");
                $stmt->execute([$user_id]);
                $new_role = $stmt->fetchColumn();
            }

            // Если введён новый пароль — обновляем его тоже
            if ($new_password !== '') {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE user SET login = ?, email = ?, role = ?, blocked = ?, password = ? WHERE id = ?");
                $stmt->execute([$new_login, $new_email, $new_role, $new_status, $hashed, $user_id]);
            } else {
                $stmt = $pdo->prepare("UPDATE user SET login = ?, email = ?, role = ?, blocked = ? WHERE id = ?");
                $stmt->execute([$new_login, $new_email, $new_role, $new_status, $user_id]);
            }

            $message = "✅ Данные сохранены.";
            $message_type = 'success';
        }
    } catch (PDOException $e) {
        $message = "Ошибка БД: " . $e->getMessage();
        $message_type = 'error';
    }
}

// === ЗАГРУЗКА ДАННЫХ ===
$stmt = $pdo->prepare("SELECT * FROM user WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: admin.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Редактирование: <?= htmlspecialchars($user['login']) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container" style="max-width: 560px;">
        <h2>✏️ Редактирование</h2>
        <p class="subtitle">Пользователь: <strong><?= htmlspecialchars($user['login']) ?></strong></p>

        <?php if ($message): ?>
            <div class="message <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Логин</label>
                <input type="text" name="login" value="<?= htmlspecialchars($user['login']) ?>" required>
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
            </div>

            <div class="form-group">
                <label>Новый пароль <small style="color:#94a3b8;">(оставьте пустым — не менять)</small></label>
                <input type="password" name="password" placeholder="Не менять">
            </div>

            <div class="form-group">
                <label>Роль</label>
                <select name="role" <?= !$is_sysadmin ? 'disabled' : '' ?>>
                    <option value="guest"    <?= $user['role'] === 'guest'    ? 'selected' : '' ?>>👋 Гость</option>
                    <option value="user"     <?= $user['role'] === 'user'     ? 'selected' : '' ?>>👤 Пользователь</option>
                    <option value="admin"    <?= $user['role'] === 'admin'    ? 'selected' : '' ?>>⚙️ Администратор</option>
                    <option value="sysadmin" <?= $user['role'] === 'sysadmin' ? 'selected' : '' ?>>🔥 Системный администратор</option>
                </select>
                <?php if (!$is_sysadmin): ?>
                    <input type="hidden" name="role" value="<?= htmlspecialchars($user['role']) ?>">
                    <small style="color:#94a3b8;">Только сисадмин может менять роли.</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label>Статус</label>
                <select name="blocked">
                    <option value="active"  <?= $user['blocked'] === 'active'  ? 'selected' : '' ?>>✅ Активен</option>
                    <option value="blocked" <?= $user['blocked'] === 'blocked' ? 'selected' : '' ?>>🚫 Заблокирован</option>
                </select>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="admin.php" class="btn" style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
                <button type="submit" class="btn">Сохранить</button>
            </div>
        </form>
    </div>
</body>
</html>