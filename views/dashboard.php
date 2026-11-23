<?php
/** @var string $login */
/** @var string $role */
/** @var string $success */
/** @var string $role_class */
/** @var string $role_label */
/** @var bool $is_admin */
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
    <h1>Добро пожаловать, <?= htmlspecialchars($login) ?>!</h1>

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

    <?php if ($role === 'sysadmin'): ?>
        <p style="color:#991b1b; margin-bottom: 20px;">Вам доступны все настройки системы.</p>
    <?php elseif ($role === 'admin'): ?>
        <p style="color:#9a3412; margin-bottom: 20px;">Вы можете управлять данными пользователей.</p>
    <?php else: ?>
        <p style="color:#64748b; margin-bottom: 20px;">Приятного пользования нашим сервисом!</p>
    <?php endif; ?>

    <?php if ($is_admin): ?>
    <a href="admin.php" class="btn" style="margin-top: 15px; text-decoration: none; text-align:center; display:block;">
        🛡️ Перейти в админ-панель
    </a>
    <?php endif; ?>

    <a href="logout.php" class="link">Выйти из аккаунта</a>
</div>
</body>
</html>