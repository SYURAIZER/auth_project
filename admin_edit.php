<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$is_sysadmin = ($_SESSION['role'] === 'sysadmin');
$my_id       = (int)$_SESSION['user_id'];
$message     = '';
$message_type = '';

$user_id = (int)($_GET['id'] ?? 0);
if ($user_id <= 0) {
    header("Location: admin.php");
    exit;
}

// === СНАЧАЛА ЗАГРУЖАЕМ ЦЕЛЬ, ПОТОМ ПРОВЕРЯЕМ ПРАВА ===
$stmt = $pdo->prepare("SELECT * FROM user WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
if (!$user) {
    header("Location: admin.php");
    exit;
}

$is_self = ($user_id === $my_id);

// 🔒 ЗАЩИТА 1: обычный админ не может даже ОТКРЫТЬ карточку сисадмина
if ($user['role'] === 'sysadmin' && !$is_sysadmin) {
    $_SESSION['admin_error'] = 'Только сисадмин может редактировать сисадмина.';
    header("Location: admin.php");
    exit;
}

// === СОХРАНЕНИЕ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_login    = trim($_POST['login'] ?? '');
    $new_email    = trim($_POST['email'] ?? '');
    $new_status   = $_POST['blocked'] ?? 'active';
    $new_password = $_POST['password'] ?? '';
    $errors = [];

    // 🔒 ЗАЩИТА 2: нельзя заблокировать самого себя
    if ($is_self && $new_status === 'blocked') {
        $errors[] = 'Нельзя заблокировать самого себя.';
    }

    // Валидация
    if ($new_login === '') {
        $errors[] = 'Логин не может быть пустым.';
    }
    if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Некорректный email.';
    }
    if (!in_array($new_status, ['active', 'blocked'], true)) {
        $errors[] = 'Некорректный статус.';
    }
    if ($new_password !== '' && strlen($new_password) < 6) {
        $errors[] = 'Пароль должен быть минимум 6 символов.';
    }

    // Роль: только сисадмин + whitelist + нельзя понизить себя
    $new_role = $user['role'];
    if ($is_sysadmin) {
        $posted_role = $_POST['role'] ?? $user['role'];
        if (!in_array($posted_role, ['sysadmin', 'admin', 'user', 'guest'], true)) {
            $errors[] = 'Некорректная роль.';
        } elseif ($is_self && $posted_role !== 'sysadmin') {
            $errors[] = 'Нельзя понизить свою роль — попросите другого сисадмина.';
        } else {
            $new_role = $posted_role;
        }
    }

    if (!$errors) {
        try {
            $check = $pdo->prepare("SELECT id FROM user WHERE (login = ? OR email = ?) AND id != ?");
            $check->execute([$new_login, $new_email, $user_id]);
            if ($check->fetch()) {
                $errors[] = 'Логин или email уже заняты другим пользователем.';
            } else {
                if ($new_password !== '') {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    // ✅ сбрасываем попытки, как в admin_change_password.php
                    $stmt = $pdo->prepare("UPDATE user SET login=?, email=?, role=?, blocked=?, password=?, failed_attempts=0 WHERE id=?");
                    $stmt->execute([$new_login, $new_email, $new_role, $new_status, $hashed, $user_id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE user SET login=?, email=?, role=?, blocked=? WHERE id=?");
                    $stmt->execute([$new_login, $new_email, $new_role, $new_status, $user_id]);
                }
                $message = '✅ Данные сохранены.';
                $message_type = 'success';

                $stmt = $pdo->prepare("SELECT * FROM user WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch();
            }
        } catch (PDOException $e) {
            $errors[] = 'Ошибка БД: ' . $e->getMessage();
        }
    }

    if ($errors) {
        $message = '❌ ' . implode(' ', $errors);
        $message_type = 'error';
    }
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
<div class="bg-animation"><span></span><span></span><span></span><span></span></div>
<div class="container" style="max-width: 560px;">
    <h2>✏️ Редактирование</h2>
    <p class="subtitle">
        Пользователь: <strong><?= htmlspecialchars($user['login']) ?></strong>
        <?php if ($is_self): ?><span class="attempts-badge">это вы</span><?php endif; ?>
    </p>

    <?php if ($message): ?>
    <div class="notification <?= $message_type ?>">
        <div class="notif-icon"><?= $message_type === 'error' ? '⚠️' : '✅' ?></div>
        <div class="notif-body">
            <div class="notif-title"><?= $message_type === 'error' ? 'Ошибка' : 'Успех' ?></div>
            <div class="notif-text"><?= htmlspecialchars($message) ?></div>
        </div>
    </div>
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
            <label>Новый пароль <small style="color:#94a3b8;">(пусто — не менять, мин. 6 символов)</small></label>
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
            <select name="blocked" <?= $is_self ? 'disabled' : '' ?>>
                <option value="active"  <?= $user['blocked'] === 'active'  ? 'selected' : '' ?>>✅ Активен</option>
                <option value="blocked" <?= $user['blocked'] === 'blocked' ? 'selected' : '' ?>>🚫 Заблокирован</option>
            </select>
            <?php if ($is_self): ?>
                <input type="hidden" name="blocked" value="<?= htmlspecialchars($user['blocked']) ?>">
                <small style="color:#94a3b8;">Свой статус менять нельзя.</small>
            <?php endif; ?>
        </div>
        <div style="display: flex; gap: 10px; margin-top: 25px;">
            <a href="admin.php" class="btn" style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
            <button type="submit" class="btn">Сохранить</button>
        </div>
    </form>
</div>
</body>
</html>