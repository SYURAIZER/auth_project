<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$is_sysadmin = ($_SESSION['role'] === 'sysadmin');
$allowed_tables = ['user', 'audit_log', 'unblock_requests', 'notes'];

$table = $_GET['name'] ?? '';
if (!in_array($table, $allowed_tables)) {
    header("Location: admin_tables.php");
    exit;
}

$message = '';
$message_type = '';

// === ОБРАБОТКА УДАЛЕНИЯ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $is_sysadmin) {
    $row_id = (int)($_POST['row_id'] ?? 0);

    if ($_POST['action'] === 'delete' && $row_id > 0) {
        try {
            // Для таблицы user защищаем сисадминов
            if ($table === 'user') {
                $stmt = $pdo->prepare("SELECT role FROM user WHERE id = ?");
                $stmt->execute([$row_id]);
                $r = $stmt->fetch();
                if ($r && $r['role'] === 'sysadmin') {
                    $message = "❌ Нельзя удалить сисадмина!";
                    $message_type = 'error';
                } else {
                    $pdo->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$row_id]);
                    $message = "🗑️ Запись #$row_id удалена.";
                    $message_type = 'success';
                }
            } else {
                $pdo->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$row_id]);
                $message = "🗑️ Запись #$row_id удалена.";
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            $message = "Ошибка БД: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// === ПАГИНАЦИЯ И ПОИСК ===
$search = trim($_GET['search'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 15;
$offset = ($page - 1) * $limit;

// Информация о колонках
$columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll();

$where = [];
$params = [];
if ($search !== '') {
    $search_conds = [];
    foreach ($columns as $col) {
        if (in_array($col['Key'], ['PRI', 'UNI']) || in_array($col['Field'], ['login', 'email', 'user_login', 'user_email', 'action', 'details'])) {
            $search_conds[] = "`{$col['Field']}` LIKE ?";
            $params[] = "%$search%";
        }
    }
    if ($search_conds) {
        $where[] = "(" . implode(" OR ", $search_conds) . ")";
    }
}

$where_sql = $where ? " WHERE " . implode(" AND ", $where) : "";

// Общее число
$stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table`" . $where_sql);
$stmt->execute($params);
$total = $stmt->fetchColumn();
$total_pages = max(1, ceil($total / $limit));

// Строки
$stmt = $pdo->prepare("SELECT * FROM `$table`" . $where_sql . " ORDER BY id DESC LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Таблица: <?= htmlspecialchars($table) ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js" defer></script>
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>📋 Таблица: <span style="color:#4facfe;"><?= htmlspecialchars($table) ?></span></h1>
                <p class="admin-subtitle">Всего записей: <strong><?= $total ?></strong></p>
            </div>
            <div class="admin-header-actions">
                <?php if ($is_sysadmin): ?>
                    <a href="admin_table_edit.php?name=<?= urlencode($table) ?>" class="btn-small btn-green">➕ Добавить запись</a>
                <?php endif; ?>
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

        <!-- ПОИСК -->
        <form class="filters" method="GET">
            <input type="hidden" name="name" value="<?= htmlspecialchars($table) ?>">
            <input type="text" name="search" placeholder="🔍 Поиск по ключевым полям" value="<?= htmlspecialchars($search) ?>">
            <button type="submit" class="btn-small btn-blue">Найти</button>
            <a href="admin_table.php?name=<?= urlencode($table) ?>" class="btn-small btn-gray">Сбросить</a>
        </form>

        <!-- ТАБЛИЦА -->
        <div class="table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <?php foreach ($columns as $col): ?>
                            <th><?= htmlspecialchars($col['Field']) ?></th>
                        <?php endforeach; ?>
                        <?php if ($is_sysadmin): ?>
                            <th>Действия</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="<?= count($columns) + ($is_sysadmin ? 1 : 0) ?>" class="empty-row">Записей нет</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $col): ?>
                                <?php
                                    $val = $row[$col['Field']];
                                    $display = $val;
                                    if (is_null($val)) $display = '—';
                                    else if (strlen($val) > 50) $display = mb_substr($val, 0, 50) . '...';
                                ?>
                                <td title="<?= htmlspecialchars($val ?? '') ?>"><?= htmlspecialchars($display) ?></td>
                            <?php endforeach; ?>

                            <?php if ($is_sysadmin): ?>
                                <td class="actions-cell">
                                    <a href="admin_table_edit.php?name=<?= urlencode($table) ?>&id=<?= $row['id'] ?>" class="btn-icon btn-edit" title="Редактировать">✏️</a>

                                    <?php
                                        // Нельзя удалять сисадминов
                                        $can_delete = true;
                                        if ($table === 'user' && ($row['role'] ?? '') === 'sysadmin') {
                                            $can_delete = false;
                                        }
                                    ?>
                                    <?php if ($can_delete): ?>
                                        <form method="POST" style="display:inline;"
                                              onsubmit="return confirmForm(this);"
                                              data-confirm="Удалить запись #<?= $row['id'] ?> из таблицы «<?= $table ?>»?"
                                              data-confirm-type="danger">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="row_id" value="<?= $row['id'] ?>">
                                            <button type="submit" class="btn-icon btn-delete" title="Удалить">🗑️</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="btn-icon" title="Сисадминов удалять нельзя" style="opacity:0.3;cursor:not-allowed;">🚫</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ПАГИНАЦИЯ -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?name=<?= urlencode($table) ?>&search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>" class="btn-small btn-gray">← Назад</a>
                <?php endif; ?>

                <span class="pagination-info">Страница <?= $page ?> из <?= $total_pages ?></span>

                <?php if ($page < $total_pages): ?>
                    <a href="?name=<?= urlencode($table) ?>&search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>" class="btn-small btn-blue">Вперёд →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>