<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: admin.php");
    exit;
}

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $comment = trim($_POST['comment'] ?? '');

    if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
        $message = "❌ Имя таблицы: только латиница, цифры и _";
        $message_type = 'error';
    } else {
        try {
            $cm = $comment !== '' ? " COMMENT='" . str_replace("'", "''", $comment) . "'" : '';
            $pdo->exec("
                CREATE TABLE `$name` (
                    id INT(11) NOT NULL AUTO_INCREMENT,
                    PRIMARY KEY (id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci $cm
            ");

            $message = "✅ Таблица «" . $name . "» создана! Добавьте в неё столбцы.";
            $message_type = 'success';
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
    <title>Создать таблицу</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="container" style="max-width: 540px;">
        <h2>➕ Создать таблицу</h2>
        <p class="subtitle">В новой таблице автоматически создастся поле <code>id</code></p>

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
                <label>Имя таблицы *</label>
                <input type="text" name="name" required placeholder="products" pattern="[a-z_][a-z0-9_]*">
                <small style="color:#94a3b8;">Только латиница, цифры и подчёркивания</small>
            </div>

            <div class="form-group">
                <label>Комментарий</label>
                <input type="text" name="comment" placeholder="Описание таблицы">
            </div>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="admin_tables.php" class="btn" style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
                <button type="submit" class="btn">Создать</button>
            </div>
        </form>
    </div>
</body>
</html>