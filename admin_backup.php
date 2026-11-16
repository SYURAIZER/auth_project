<?php
session_start();
require 'db.php';   // отсюда берём $host, $db, $user, $pass

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: login.php");
    exit;
}

$backup_dir = dirname(__DIR__) . '/auth_backups';
if (!is_dir($backup_dir)) mkdir($backup_dir, 0750, true);

// Закрываем папку от прямого скачивания через веб
if (!file_exists($backup_dir . '/.htaccess')) {
    file_put_contents($backup_dir . '/.htaccess', "Require all denied\n");
}

$message = '';
$message_type = '';

// Белый список имён — защита от path traversal
function valid_backup_name(string $name): bool {
    return (bool)preg_match('/^backup_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql$/', $name);
}

// Временный файл с паролем (чтобы не светить его в списке процессов)
function make_cnf(string $host, string $user, string $pass): string {
    $cnf = tempnam(sys_get_temp_dir(), 'bkc');
    file_put_contents($cnf, "[client]\nhost=\"$host\"\nuser=\"$user\"\npassword=\"$pass\"\n");
    chmod($cnf, 0600);
    return $cnf;
}

// === СКАЧИВАНИЕ (до вывода HTML) ===
if (isset($_GET['download'])) {
    $name = $_GET['download'];
    if (valid_backup_name($name) && file_exists("$backup_dir/$name")) {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize("$backup_dir/$name"));
        readfile("$backup_dir/$name");
        exit;
    }
    header("Location: admin_backup.php");
    exit;
}

// === ДЕЙСТВИЯ ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $file = "$backup_dir/$name";
        $err  = "$backup_dir/err.txt";
        $cnf  = make_cnf($host, $user, $pass);

        $cmd = 'mysqldump --defaults-extra-file=' . escapeshellarg($cnf)
             . ' --single-transaction --routines --triggers --events'
             . ' --default-character-set=utf8mb4 --add-drop-table'
             . ' ' . escapeshellarg($db)
             . ' > ' . escapeshellarg($file)
             . ' 2> ' . escapeshellarg($err);

        exec($cmd, $out, $code);
        unlink($cnf);
        $error_text = trim(@file_get_contents($err));
        @unlink($err);

        if ($code === 0 && file_exists($file) && filesize($file) > 1000) {
            $message = "✅ Бэкап создан: $name (" . round(filesize($file)/1024, 1) . " КБ). Процедуры и триггеры включены.";
            $message_type = 'success';
        } else {
            @unlink($file);
            $message = "❌ Ошибка mysqldump (код $code): " . ($error_text ?: 'проверь, что mysqldump установлен');
            $message_type = 'error';
        }
    }

    elseif ($action === 'delete') {
        $name = $_POST['name'] ?? '';
        if (valid_backup_name($name) && file_exists("$backup_dir/$name")) {
            unlink("$backup_dir/$name");
            $message = "🗑️ Бэкап удалён.";
            $message_type = 'success';
        }
    }

    elseif ($action === 'restore') {
        $name = $_POST['name'] ?? '';
        if (valid_backup_name($name) && file_exists("$backup_dir/$name")) {
            $file = "$backup_dir/$name";
            $err  = "$backup_dir/err.txt";
            $cnf  = make_cnf($host, $user, $pass);

            $cmd = 'mysql --defaults-extra-file=' . escapeshellarg($cnf)
                 . ' --default-character-set=utf8mb4'
                 . ' ' . escapeshellarg($db)
                 . ' < ' . escapeshellarg($file)
                 . ' 2> ' . escapeshellarg($err);

            exec($cmd, $out, $code);
            unlink($cnf);
            $error_text = trim(@file_get_contents($err));
            @unlink($err);

            if ($code === 0) {
                $message = "✅ База восстановлена из $name. Все таблицы, процедуры и триггеры перезаписаны.";
                $message_type = 'success';
            } else {
                $message = "❌ Ошибка восстановления: $error_text";
                $message_type = 'error';
            }
        }
    }
}

// === СПИСОК ===
$backups = [];
foreach (glob("$backup_dir/backup_*.sql") ?: [] as $f) {
    $backups[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
}
usort($backups, fn($a, $b) => $b['time'] <=> $a['time']);
$total_size = array_sum(array_column($backups, 'size'));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<title>Резервное копирование</title>
<link rel="stylesheet" href="style.css">
</head>
<body class="admin-page">
<div class="bg-animation"><span></span><span></span><span></span><span></span></div>
<div class="admin-container">

<div class="admin-header">
<div>
<h1>💾 Резервное копирование</h1>
<p class="admin-subtitle">База: <strong><?= htmlspecialchars($db) ?></strong> • таблицы + процедуры + триггеры</p>
</div>
<div class="admin-header-actions">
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

<div class="stats-grid">
<div class="stat-card stat-blue">
<div class="stat-value"><?= count($backups) ?></div>
<div class="stat-label">Всего копий</div>
</div>
<div class="stat-card stat-purple">
<div class="stat-value"><?= round($total_size/1024, 1) ?></div>
<div class="stat-label">Общий размер, КБ</div>
</div>
<div class="stat-card stat-dark">
<div class="stat-value" style="font-size:16px;"><?= $backups ? date('d.m.Y H:i', $backups[0]['time']) : '—' ?></div>
<div class="stat-label">Последний бэкап</div>
</div>
</div>

<form method="POST" style="margin-bottom:20px;">
<input type="hidden" name="action" value="create">
<button type="submit" class="btn-small btn-green" style="padding:14px 22px; font-size:15px;">
➕ Создать бэкап сейчас
</button>
</form>

<div class="table-wrapper">
<table class="admin-table">
<thead>
<tr><th>Файл</th><th>Дата</th><th>Размер</th><th>Действия</th></tr>
</thead>
<tbody>
<?php if (!$backups): ?>
<tr><td colspan="4" class="empty-row">Бэкапов пока нет — создай первый</td></tr>
<?php else: foreach ($backups as $b): ?>
<tr>
<td><code><?= htmlspecialchars($b['name']) ?></code></td>
<td><?= date('d.m.Y H:i:s', $b['time']) ?></td>
<td><?= round($b['size']/1024, 1) ?> КБ</td>
<td class="actions-cell">
<a href="?download=<?= urlencode($b['name']) ?>" class="btn-icon" title="Скачать">⬇️</a>

<form method="POST" style="display:inline;"
      onsubmit="return confirm('ВОССТАНОВИТЬ базу из <?= $b['name'] ?>?\n\nВсе текущие данные будут ПЕРЕЗАПИСАНЫ. Это необратимо!');">
<input type="hidden" name="action" value="restore">
<input type="hidden" name="name" value="<?= htmlspecialchars($b['name']) ?>">
<button type="submit" class="btn-icon" title="Восстановить">♻️</button>
</form>

<form method="POST" style="display:inline;"
      onsubmit="return confirm('Удалить бэкап <?= $b['name'] ?>?');">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="name" value="<?= htmlspecialchars($b['name']) ?>">
<button type="submit" class="btn-icon btn-delete" title="Удалить">🗑️</button>
</form>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>

<p style="margin-top:20px; color:#64748b; font-size:13px; line-height:1.7;">
<strong>Что попадает в копию:</strong> все таблицы с данными, хранимые процедуры
(<code>sp_LoginUser</code>, <code>sp_RegisterUser</code>, <code>sp_RecordFailedAttempt</code>,
<code>sp_ResetFailedAttempts</code>), триггеры (<code>trg_protect_sysadmin_delete</code>,
<code>trg_protect_sysadmin_update</code> и др.), индексы и внешние ключи.<br>
<strong>Команда:</strong> <code>mysqldump --single-transaction --routines --triggers --events</code>
</p>

</div>
</body>
</html>