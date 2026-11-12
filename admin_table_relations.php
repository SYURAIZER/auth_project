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

$message = '';
$message_type = '';

// === СОЗДАНИЕ СВЯЗИ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_fk') {
        $column  = $_POST['column'] ?? '';
        $ref_table = $_POST['ref_table'] ?? '';
        $ref_column = $_POST['ref_column'] ?? 'id';
        $on_delete = $_POST['on_delete'] ?? 'RESTRICT';

        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $column) ||
            !preg_match('/^[a-z_][a-z0-9_]*$/', $ref_table) ||
            !preg_match('/^[a-z_][a-z0-9_]*$/', $ref_column)) {
            $message = "❌ Недопустимые имена.";
            $message_type = 'error';
        } else {
            try {
                $fk_name = "fk_{$table}_{$column}";
                $pdo->exec("
                    ALTER TABLE `$table`
                    ADD CONSTRAINT `$fk_name`
                    FOREIGN KEY (`$column`) REFERENCES `$ref_table`(`$ref_column`)
                    ON DELETE $on_delete ON UPDATE CASCADE
                ");
                $message = "✅ Связь добавлена!";
                $message_type = 'success';
            } catch (PDOException $e) {
                $message = "Ошибка: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }

    // === УДАЛЕНИЕ СВЯЗИ ===
    if ($_POST['action'] === 'drop_fk') {
        $fk_name = $_POST['fk_name'] ?? '';
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $fk_name)) {
            $message = "❌ Недопустимое имя связи.";
            $message_type = 'error';
        } else {
            try {
                $pdo->exec("ALTER TABLE `$table` DROP FOREIGN KEY `$fk_name`");
                $message = "🗑️ Связь удалена.";
                $message_type = 'success';
            } catch (PDOException $e) {
                $message = "Ошибка: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Все таблицы БД
$all_tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

// Столбцы нашей таблицы
$columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll();

// Существующие FK
$stmt = $pdo->prepare("
    SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = 'project_nemkin' AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL
");
$stmt->execute([$table]);
$fks = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Связи: <?= htmlspecialchars($table) ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js" defer></script>
</head>
<body>
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>🔗 Связи таблицы: <span style="color:#4facfe;"><?= htmlspecialchars($table) ?></span></h1>
                <p class="admin-subtitle">Внешние ключи (Foreign Keys)</p>
            </div>
            <div class="admin-header-actions">
                <a href="admin_table_structure.php?name=<?= urlencode($table) ?>" class="btn-small btn-blue">📐 Структура</a>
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

        <h3 style="margin: 15px 0 10px; color:#1e3c72;">Существующие связи</h3>
        <?php if (empty($fks)): ?>
            <p style="color:#94a3b8; padding: 15px; background:#f8faff; border-radius: 10px;">Связей нет.</p>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr><th>Имя</th><th>Столбец</th><th>→ Ссылается</th><th>Действие</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($fks as $fk): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($fk['CONSTRAINT_NAME']) ?></code></td>
                            <td><strong><?= htmlspecialchars($fk['COLUMN_NAME']) ?></strong></td>
                            <td>📋 <?= htmlspecialchars($fk['REFERENCED_TABLE_NAME']) ?>.<strong><?= htmlspecialchars($fk['REFERENCED_COLUMN_NAME']) ?></strong></td>
                            <td>
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirmForm(this);"
                                      data-confirm="Удалить связь «<?= $fk['CONSTRAINT_NAME'] ?>»?"
                                      data-confirm-type="danger">
                                    <input type="hidden" name="action" value="drop_fk">
                                    <input type="hidden" name="fk_name" value="<?= htmlspecialchars($fk['CONSTRAINT_NAME']) ?>">
                                    <button type="submit" class="btn-icon btn-delete">🗑️</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3 style="margin: 25px 0 10px; color:#1e3c72;">➕ Добавить связь</h3>
        <form method="POST" class="filters" style="flex-direction: column; align-items: stretch;">
            <input type="hidden" name="action" value="add_fk">

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <div class="form-group" style="flex:1; margin:0;">
                    <label>Столбец в этой таблице</label>
                    <select name="column" required>
                        <?php foreach ($columns as $c): ?>
                            <?php if ($c['Key'] !== 'PRI'): ?>
                                <option value="<?= htmlspecialchars($c['Field']) ?>"><?= htmlspecialchars($c['Field']) ?> (<?= htmlspecialchars($c['Type']) ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="flex:1; margin:0;">
                    <label>Ссылается на таблицу</label>
                    <select name="ref_table" required>
                        <?php foreach ($all_tables as $t): ?>
                            <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="flex:1; margin:0;">
                    <label>Столбец в целевой таблице</label>
                    <input type="text" name="ref_column" value="id" required>
                </div>

                <div class="form-group" style="flex:1; margin:0;">
                    <label>При удалении</label>
                    <select name="on_delete">
                        <option value="RESTRICT">RESTRICT (запретить)</option>
                        <option value="CASCADE">CASCADE (удалить)</option>
                        <option value="SET NULL">SET NULL</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn-small btn-green" style="align-self:flex-start;">🔗 Создать связь</button>
        </form>
    </div>
</body>
</html>