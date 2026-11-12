<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: admin.php");
    exit;
}

$allowed_tables = ['user', 'audit_log', 'unblock_requests', 'notes'];
$table = $_GET['name'] ?? '';
if (!in_array($table, $allowed_tables)) {
    header("Location: admin_tables.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$is_edit = ($id > 0);
$message = '';
$message_type = '';

// Получаем информацию о колонках
$columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll();

// Загружаем данные (если редактируем)
$row = [];
if ($is_edit) {
    $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        header("Location: admin_table.php?name=" . urlencode($table));
        exit;
    }
}

// === СОХРАНЕНИЕ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [];
    $fields = [];
    $placeholders = [];

    foreach ($columns as $col) {
        $field = $col['Field'];
        // Пропускаем id при создании (автоинкремент)
        if ($field === 'id' && !$is_edit) continue;
        // Пропускаем поля с CURRENT_TIMESTAMP при вставке
        if ($field === 'password_created_at' && !$is_edit) continue;
        if ($field === 'created_at' && !$is_edit) continue;

        $value = $_POST[$field] ?? '';

        // Особая обработка пароля
        if ($table === 'user' && $field === 'password' && $value !== '' && !$is_edit) {
            $value = password_hash($value, PASSWORD_DEFAULT);
        } elseif ($table === 'user' && $field === 'password' && $is_edit && $value !== '') {
            $value = password_hash($value, PASSWORD_DEFAULT);
        } elseif ($table === 'user' && $field === 'password' && $is_edit && $value === '') {
            continue; // не меняем пароль
        }

        $data[$field] = $value;
        $fields[] = "`$field`";
        $placeholders[] = "?";
    }

    try {
        if ($is_edit) {
            $set = [];
            foreach (array_keys($data) as $f) $set[] = "`$f` = ?";
            $sql = "UPDATE `$table` SET " . implode(", ", $set) . " WHERE id = ?";
            $params = array_values($data);
            $params[] = $id;
        } else {
            $sql = "INSERT INTO `$table` (" . implode(", ", $fields) . ") VALUES (" . implode(", ", $placeholders) . ")";
            $params = array_values($data);
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $message = $is_edit ? "✅ Запись обновлена!" : "✅ Запись создана!";
        $message_type = 'success';

        // Обновляем данные
        if ($is_edit) {
            $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
        }
    } catch (PDOException $e) {
        $message = "Ошибка БД: " . $e->getMessage();
        $message_type = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?= $is_edit ? 'Редактирование' : 'Создание' ?>: <?= htmlspecialchars($table) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container" style="max-width: 640px;">
        <h2><?= $is_edit ? '✏️ Редактирование' : '➕ Создание' ?> записи</h2>
        <p class="subtitle">Таблица: <strong><?= htmlspecialchars($table) ?></strong><?= $is_edit ? " (ID: $id)" : '' ?></p>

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
            <?php foreach ($columns as $col): ?>
                <?php
                    $field = $col['Field'];
                    $type  = $col['Type'];
                    $null  = $col['Null'];
                    $key   = $col['Key'];
                    $default = $col['Default'];

                    // Пропускаем автоинкрементный id при создании
                    if ($field === 'id' && !$is_edit) continue;
                    // Пропускаем авто-поля при создании
                    if (in_array($field, ['password_created_at', 'created_at']) && !$is_edit) continue;

                    $value = $row[$field] ?? '';

                    // Enum: разбираем значения
                    $enum_values = [];
                    if (preg_match("/^enum\((.*)\)$/", $type, $m)) {
                        preg_match_all("/'([^']*)'/", $m[1], $matches);
                        $enum_values = $matches[1];
                    }
                ?>

                <div class="form-group">
                    <label>
                        <code><?= htmlspecialchars($field) ?></code>
                        <small style="color:#94a3b8;"> — <?= htmlspecialchars($type) ?></small>
                        <?php if ($key === 'PRI'): ?><span style="color:#ef4444;"> (PK)</span><?php endif; ?>
                        <?php if ($key === 'UNI'): ?><span style="color:#f59e0b;"> (UNIQUE)</span><?php endif; ?>
                    </label>

                    <?php if ($enum_values): ?>
                        <select name="<?= htmlspecialchars($field) ?>" <?= $null === 'NO' && $default === null ? 'required' : '' ?>>
                            <?php if ($null === 'YES'): ?>
                                <option value="">— NULL —</option>
                            <?php endif; ?>
                            <?php foreach ($enum_values as $v): ?>
                                <option value="<?= htmlspecialchars($v) ?>" <?= $value === $v ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($v) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif (strpos($type, 'text') !== false): ?>
                        <textarea name="<?= htmlspecialchars($field) ?>" rows="4"><?= htmlspecialchars($value ?? '') ?></textarea>
                    <?php elseif ($field === 'password'): ?>
                        <input type="password" name="<?= htmlspecialchars($field) ?>"
                               placeholder="<?= $is_edit ? 'Оставьте пустым — не менять' : 'Введите пароль' ?>"
                               <?= $is_edit ? '' : 'required' ?>>
                    <?php elseif (strpos($type, 'int') !== false): ?>
                        <input type="number" name="<?= htmlspecialchars($field) ?>" value="<?= htmlspecialchars($value ?? '') ?>">
                    <?php elseif (strpos($type, 'datetime') !== false || strpos($type, 'date') !== false): ?>
                        <input type="datetime-local" name="<?= htmlspecialchars($field) ?>"
                               value="<?= $value ? date('Y-m-d\TH:i', strtotime($value)) : '' ?>">
                    <?php else: ?>
                        <input type="text" name="<?= htmlspecialchars($field) ?>" value="<?= htmlspecialchars($value ?? '') ?>">
                    <?php endif; ?>

                    <small style="color:#94a3b8;">
                        Null: <?= $null ?> | Default: <?= $default !== null ? htmlspecialchars($default) : '—' ?>
                    </small>
                </div>
            <?php endforeach; ?>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="admin_table.php?name=<?= urlencode($table) ?>" class="btn"
                   style="background:#cbd5e1; box-shadow:none; text-decoration:none; text-align:center;">← Назад</a>
                <button type="submit" class="btn"><?= $is_edit ? 'Сохранить' : 'Создать' ?></button>
            </div>
        </form>
    </div>
</body>
</html>