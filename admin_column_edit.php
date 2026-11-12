<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: admin.php");
    exit;
}

$table  = $_GET['table'] ?? '';
$column = $_GET['column'] ?? ''; // если пусто — создаём новый
if (!preg_match('/^[a-z_][a-z0-9_]*$/', $table)) {
    header("Location: admin_tables.php");
    exit;
}
$is_edit = ($column !== '');

$message = '';
$message_type = '';

// Разрешённые типы данных (безопасный whitelist)
$allowed_types = [
    'INT'         => 'INT',
    'BIGINT'      => 'BIGINT',
    'VARCHAR(50)' => 'VARCHAR(50)',
    'VARCHAR(100)'=> 'VARCHAR(100)',
    'VARCHAR(255)'=> 'VARCHAR(255)',
    'TEXT'        => 'TEXT',
    'DATETIME'    => 'DATETIME',
    'DATE'        => 'DATE',
    'TINYINT(1)'  => 'TINYINT(1) — для чекбоксов',
    'ENUM'        => 'ENUM (укажите значения)',
];

// Загрузка данных (если редактируем)
$col_data = [
    'Field'   => '',
    'Type'    => 'VARCHAR(255)',
    'Null'    => 'YES',
    'Default' => '',
    'Extra'   => '',
    'Comment' => '',
    'EnumValues' => '',
];

if ($is_edit) {
    $stmt = $pdo->prepare("SHOW FULL COLUMNS FROM `$table` WHERE Field = ?");
    $stmt->execute([$column]);
    $found = $stmt->fetch();
    if (!$found) {
        header("Location: admin_table_structure.php?name=" . urlencode($table));
        exit;
    }
    $col_data = $found;

    if (preg_match("/^enum\((.*)\)$/", $found['Type'], $m)) {
        preg_match_all("/'([^']*)'/", $m[1], $matches);
        $col_data['EnumValues'] = implode(',', $matches[1]);
    }
}

// === СОХРАНЕНИЕ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field   = trim($_POST['field'] ?? '');
    $type    = $_POST['type'] ?? 'VARCHAR(255)';
    $null    = isset($_POST['null']) ? 'NULL' : 'NOT NULL';
    $default = trim($_POST['default'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    $auto    = isset($_POST['auto_increment']) ? 'AUTO_INCREMENT' : '';
    $enum_vals = trim($_POST['enum_values'] ?? '');

    $errors = [];
    if (!preg_match('/^[a-z_][a-z0-9_]*$/', $field)) {
        $errors[] = "Имя столбца может содержать только латинские буквы, цифры и _.";
    }

    if ($type === 'ENUM') {
        if ($enum_vals === '') {
            $errors[] = "Укажите значения ENUM через запятую.";
        } else {
            $vals = array_map('trim', explode(',', $enum_vals));
            $quoted = array_map(fn($v) => "'" . str_replace("'", "''", $v) . "'", $vals);
            $final_type = "ENUM(" . implode(",", $quoted) . ")";
        }
    } else {
        if (!array_key_exists($type, $allowed_types)) {
            $errors[] = "Недопустимый тип данных.";
        }
        $final_type = $type;
    }

    if (empty($errors)) {
        try {
            $default_sql = '';
            if ($default !== '') {
                if (in_array($type, ['INT','BIGINT','TINYINT(1)']) && is_numeric($default)) {
                    $default_sql = " DEFAULT " . (int)$default;
                } elseif ($default === 'NULL') {
                    $default_sql = " DEFAULT NULL";
                } else {
                    $default_sql = " DEFAULT '" . str_replace("'", "''", $default) . "'";
                }
            }
            $comment_sql = $comment !== '' ? " COMMENT '" . str_replace("'", "''", $comment) . "'" : '';

            if ($is_edit) {
                $sql = "ALTER TABLE `$table` CHANGE `$column` `$field` $final_type $null $auto $default_sql $comment_sql";
            } else {
                $sql = "ALTER TABLE `$table` ADD `$field` $final_type $null $auto $default_sql $comment_sql";
            }

            $pdo->exec($sql);
            $message = $is_edit ? "✅ Столбец обновлён!" : "✅ Столбец добавлен!";
            $message_type = 'success';

            // Редирект на структуру
            header("Refresh: 1; url=admin_table_structure.php?name=" . urlencode($table));
        } catch (PDOException $e) {
            $message = "Ошибка БД: " . $e->getMessage();
            $message_type = 'error';
        }
    } else {
        $message = implode(" ", $errors);
        $message_type = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= $is_edit ? 'Изменить' : 'Добавить' ?> столбец</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="container" style="max-width: 640px;">
        <h2><?= $is_edit ? '✏️ Изменить' : '➕ Добавить' ?> столбец</h2>
        <p class="subtitle">Таблица: <strong><?= htmlspecialchars($table) ?></strong><?= $is_edit ? " • Столбец: $column" : '' ?></p>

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
                <label>Имя столбца *</label>
                <input type="text" name="field" required
                       value="<?= htmlspecialchars($col_data['Field']) ?>"
                       placeholder="new_column_name">
            </div>

            <div class="form-group">
                <label>Тип данных *</label>
                <select name="type" id="typeSelect" onchange="toggleEnum()" required>
                    <?php foreach ($allowed_types as $k => $v): ?>
                        <option value="<?= $k ?>" <?= strpos($col_data['Type'], $k) === 0 ? 'selected' : '' ?>>
                            <?= $v ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="enumWrap" style="display:none;">
                <label>Значения ENUM (через запятую)</label>
                <input type="text" name="enum_values" value="<?= htmlspecialchars($col_data['EnumValues']) ?>"
                       placeholder="active,blocked,pending">
            </div>

            <div class="form-group checkbox-group">
                <input type="checkbox" name="null" id="nullCheck" <?= $col_data['Null'] === 'YES' ? 'checked' : '' ?>>
                <label for="nullCheck" style="margin:0;cursor:pointer;">Разрешить NULL</label>
            </div>

            <div class="form-group checkbox-group">
                <input type="checkbox" name="auto_increment" id="aiCheck" <?= $col_data['Extra'] === 'auto_increment' ? 'checked' : '' ?>>
                <label for="aiCheck" style="margin:0;cursor:pointer;">AUTO_INCREMENT (для id)</label>
            </div>

            <div class="form-group">
                <label>Значение по умолчанию</label>
                <input type="text" name="default" value="<?= htmlspecialchars($col_data['Default'] ?? '') ?>" placeholder="Не обязательно">
            </div>

            <div class="form-group">
                <label>Комментарий</label>
                <input type="text" name="comment" value="<?= htmlspecialchars($col_data['Comment']) ?>" placeholder="Описание поля">
            </div>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="admin_table_structure.php?name=<?= urlencode($table) ?>" class="btn"
                   style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
                <button type="submit" class="btn"><?= $is_edit ? 'Сохранить' : 'Добавить' ?></button>
            </div>
        </form>
    </div>

    <script>
        function toggleEnum() {
            const t = document.getElementById('typeSelect').value;
            document.getElementById('enumWrap').style.display = (t === 'ENUM') ? 'block' : 'none';
        }
        toggleEnum();
    </script>
</body>
</html>