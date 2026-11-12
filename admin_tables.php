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

// Защищённые таблицы — их нельзя удалять
$protected = ['user', 'audit_log', 'unblock_requests'];

// === СОЗДАНИЕ / УДАЛЕНИЕ ТАБЛИЦЫ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_sysadmin && isset($_POST['action'])) {
    if ($_POST['action'] === 'drop_table') {
        $tbl = $_POST['table'] ?? '';
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $tbl)) {
            $message = "❌ Недопустимое имя таблицы.";
            $message_type = 'error';
        } elseif (in_array($tbl, $protected)) {
            $message = "❌ Нельзя удалить защищённую таблицу «" . $tbl . "».";
            $message_type = 'error';
        } else {
            try {
                $pdo->exec("DROP TABLE `$tbl`");
               $message = "🗑️ Таблица «" . $tbl . "» удалена.";
                $message_type = 'success';
            } catch (PDOException $e) {
                $message = "Ошибка: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Получаем все таблицы БД
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

$tables_info = [];
foreach ($tables as $t) {
    $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $cols  = $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll();
    $fks   = $pdo->query("
        SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = 'project_nemkin' AND TABLE_NAME = '$t' AND REFERENCED_TABLE_NAME IS NOT NULL
    ")->fetchColumn();
    $tables_info[$t] = ['count' => $count, 'cols' => count($cols), 'fks' => $fks];
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Управление таблицами</title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js" defer></script>
</head>
<body>
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>🗄️ Управление таблицами</h1>
                <p class="admin-subtitle">База данных: <strong>project_nemkin</strong> • Всего таблиц: <strong><?= count($tables) ?></strong></p>
            </div>
            <div class="admin-header-actions">
                <?php if ($is_sysadmin): ?>
                    <a href="admin_table_create.php" class="btn-small btn-green">➕ Создать таблицу</a>
                <?php endif; ?>
                <a href="admin.php" class="btn-small btn-gray">← К админ-панели</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="notification <?= $message_type ?>">
                <div class="notif-icon"><?= $message_type === 'error' ? '⚠️' : '✅' ?></div>
                <div class="notif-body">
                    <div class="notif-title"><?= $message_type === 'error' ? 'Ошибка' : 'Успех' ?></div>
                    <div class="notif-text"><?= htmlspecialchars($message) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <div class="table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Таблица</th>
                        <th>Строк</th>
                        <th>Столбцов</th>
                        <th>Связей (FK)</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tables_info as $name => $info): ?>
                    <tr>
                        <td><strong>📋 <?= htmlspecialchars($name) ?></strong></td>
                        <td><?= $info['count'] ?></td>
                        <td><?= $info['cols'] ?></td>
                        <td>
                            <?php if ($info['fks'] > 0): ?>
                                <span class="attempts-badge">🔗 <?= $info['fks'] ?></span>
                            <?php else: ?>
                                <span style="color:#94a3b8;">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="actions-cell">
                            <a href="admin_table.php?name=<?= urlencode($name) ?>" class="btn-icon btn-edit" title="Данные">📊</a>
                            <a href="admin_table_structure.php?name=<?= urlencode($name) ?>" class="btn-icon btn-password" title="Структура">📐</a>
                            <a href="admin_table_relations.php?name=<?= urlencode($name) ?>" class="btn-icon btn-reset" title="Связи">🔗</a>
                            <?php if ($is_sysadmin && !in_array($name, $protected)): ?>
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirmForm(this);"
                                      data-confirm="УДАЛИТЬ таблицу «<?= $name ?>» со всеми данными? Это необратимо!"
                                      data-confirm-type="danger">
                                    <input type="hidden" name="action" value="drop_table">
                                    <input type="hidden" name="table" value="<?= htmlspecialchars($name) ?>">
                                    <button type="submit" class="btn-icon btn-delete" title="Удалить таблицу">🗑️</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>