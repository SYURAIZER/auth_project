<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$success = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Определяем класс бейджа по роли
$role_class = match($_SESSION['role']) {
    'sysadmin' => 'role-sysadmin',
    'admin'    => 'role-admin',
    'user'     => 'role-user',
    default    => 'role-guest'
};

$role_label = match($_SESSION['role']) {
    'sysadmin' => '🔥 Системный администратор',
    'admin'    => '⚙️ Администратор',
    'user'     => '👤 Пользователь',
    default    => '👋 Гость'
};
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Личный кабинет</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container dashboard">
        <h1>Добро пожаловать, <?= htmlspecialchars($_SESSION['login']) ?>!</h1>
        
<?php if ($success): ?>
    <div class="notification success" style="text-align:left;">
        <div class="notif-icon">✅</div>
        <div class="notif-body">
            <div class="notif-title">Успех</div>
            <div class="notif-text"><?= htmlspecialchars($success) ?></div>
        </div>
    </div>
<?php endif; ?>

        <div class="role-badge <?= $role_class ?>">
            <?= $role_label ?>
        </div>

        <?php if ($_SESSION['role'] === 'sysadmin'): ?>
            <p style="color:#991b1b; margin-bottom: 20px;">Вам доступны все настройки системы.</p>
        <?php elseif ($_SESSION['role'] === 'admin'): ?>
            <p style="color:#9a3412; margin-bottom: 20px;">Вы можете управлять данными пользователей.</p>
        <?php else: ?>
            <p style="color:#64748b; margin-bottom: 20px;">Приятного пользования нашим сервисом!</p>
        <?php endif; ?>

        <a href="logout.php" class="link">Выйти из аккаунта</a>
    </div>
</body>
</html>

<?php if ($_SESSION['role'] === 'sysadmin' || $_SESSION['role'] === 'admin'): ?>
    <a href="admin.php" class="btn" style="margin-top: 15px; text-decoration: none; text-align:center; display:block;">
        🛡️ Перейти в админ-панель
    </a>
<?php endif; ?>