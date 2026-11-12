<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: admin.php");
    exit;
}

$table = $_GET['name'] ?? '';
if (!preg_match('/^[a-z_][a-z0-9_]*$/', $table)) {
    header("Location: admin_tables.php");
    exit;
}

$protected_fields = [
    'user' => ['id', 'login', 'password', 'email', 'role'],
];

$message = '';
$message_type = '';

// === УДАЛЕНИЕ СТОЛБЦА ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'drop_column') {
        $col = $_POST['column'] ?? '';
        $is_protected = isset($protected_fields[$table]) && in_array($col, $protected_fields[$table]);
        if ($is_protected) {
            $message = "❌ Столбец «" . $col . "» защищён от удаления (критичен для системы).";
            $message_type = 'error';
        } elseif (!preg_match('/^[a-z_][a-z0-9_]*$/', $col)) {
            $message = "❌ Недопустимое имя столбца.";
            $message_type = 'error';
        } else {
            try {
                $pdo->exec("ALTER TABLE `$table` DROP COLUMN `$col`");
               $message = "🗑️ Столбец «" . $col . "» удалён.";
                $message_type = 'success';
            } catch (PDOException $e) {
                $message = "Ошибка: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Структура
$columns = $pdo->query("SHOW FULL COLUMNS FROM `$table`")->fetchAll();
$indexes = $pdo->query("SHOW INDEX FROM `$table`")->fetchAll();

// Внешние ключи
$stmt = $pdo->prepare("
    SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = 'project_nemkin' AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL
");
$stmt->execute([$table]);
$foreign_keys = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Структура: <?= htmlspecialchars($table) ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js" defer></script>
</head>
<body>
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>📐 Структура: <span style="color:#4facfe;"><?= htmlspecialchars($table) ?></span></h1>
                <p class="admin-subtitle">Столбцов: <?= count($columns) ?> • Индексов: <?= count($indexes) ?> • Связей: <?= count($foreign_keys) ?></p>
            </div>
            <div class="admin-header-actions">
                <a href="admin_column_edit.php?table=<?= urlencode($table) ?>" class="btn-small btn-green">➕ Добавить столбец</a>
                <a href="admin_table.php?name=<?= urlencode($table) ?>" class="btn-small btn-blue">📊 Данные</a>
                <a href="admin_tables.php" class="btn-small btn-gray">← К таблицам</a>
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

        <h3 style="margin: 15px 0 10px; color:#1e3c72;">Столбцы</h3>
        <div class="table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Имя</th>
                        <th>Тип</th>
                        <th>Null</th>
                        <th>Default</th>
                        <th>Key</th>
                        <th>Extra</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($columns as $i => $c): ?>
                    <?php
                        $is_protected = isset($protected_fields[$table]) && in_array($c['Field'], $protected_fields[$table]);
                    ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= htmlspecialchars($c['Field']) ?></strong></td>
                        <td><code><?= htmlspecialchars($c['Type']) ?></code></td>
                        <td><?= $c['Null'] === 'YES' ? '✔' : '—' ?></td>
                        <td><?= $c['Default'] !== null ? htmlspecialchars($c['Default']) : '—' ?></td>
                        <td>
                            <?php if ($c['Key'] === 'PRI'): ?><span class="status-badge status-blocked">PRI</span>
                            <?php elseif ($c['Key'] === 'UNI'): ?><span class="attempts-badge">UNI</span>
                            <?php elseif ($c['Key'] === 'MUL'): ?><span class="role-badge role-guest">MUL</span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($c['Extra'] ?: '—') ?></td>
                        <td class="actions-cell">
                            <a href="admin_column_edit.php?table=<?= urlencode($table) ?>&column=<?= urlencode($c['Field']) ?>" class="btn-icon btn-edit" title="Изменить">✏️</a>
                            <?php if (!$is_protected): ?>
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirmForm(this);"
                                      data-confirm="Удалить столбец «<?= $c['Field'] ?>»? Данные в этом столбце будут потеряны!"
                                      data-confirm-type="danger">
                                    <input type="hidden" name="action" value="drop_column">
                                    <input type="hidden" name="column" value="<?= htmlspecialchars($c['Field']) ?>">
                                    <button type="submit" class="btn-icon btn-delete" title="Удалить столбец">🗑️</button>
                                </form>
                            <?php else: ?>
                                <span class="btn-icon" style="opacity:0.3;cursor:not-allowed;" title="Защищённый столбец">🔒</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h3 style="margin: 25px 0 10px; color:#1e3c72;">🔗 Внешние ключи</h3>
        <?php if (empty($foreign_keys)): ?>
            <p style="color:#94a3b8; padding: 15px; background:#f8faff; border-radius: 10px;">У этой таблицы нет связей с другими таблицами.</p>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr><th>Имя ключа</th><th>Столбец</th><th>→ Ссылается на</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($foreign_keys as $fk): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($fk['CONSTRAINT_NAME']) ?></code></td>
                            <td><strong><?= htmlspecialchars($fk['COLUMN_NAME']) ?></strong></td>
                            <td>📋 <?= htmlspecialchars($fk['REFERENCED_TABLE_NAME']) ?>.<strong><?= htmlspecialchars($fk['REFERENCED_COLUMN_NAME']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>