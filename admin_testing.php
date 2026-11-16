<?php
set_time_limit(60);
ini_set('max_execution_time', 60);
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: login.php");
    exit;
}

$message = '';
$message_type = '';

// === ОБРАБОТКА ЗАГРУЗКИ И ЗАПУСКА ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['test_file'])) {
    $file = $_FILES['test_file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if ($ext === 'json') {
        $tmp_path = $file['tmp_name'];
        $json_data = file_get_contents($tmp_path);
        $users = json_decode($json_data, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $message = "❌ Ошибка в JSON: " . json_last_error_msg();
            $message_type = 'error';
        } else {
            // Сохраняем входной файл
            $input_path = __DIR__ . '/uploads/test_input.json';
            if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0777, true);
            file_put_contents($input_path, json_encode($users, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            
            // Запускаем Python-скрипт
            $output_path = __DIR__ . '/uploads/report.json';
            $python_script = __DIR__ . '/selenium_runner.py';
            
            $command = escapeshellcmd("python3 $python_script $input_path $output_path 2>&1");
            exec($command, $output, $return_code);
            
            if (file_exists($output_path)) {
    $rep = json_decode(file_get_contents($output_path), true) ?: [];
    $ok = 0;
    foreach ($rep as $r) {
        if (strpos($r['site_status'] ?? '', 'Успех') !== false) $ok++;
    }
    $total_rep = count($rep);
    if ($ok === $total_rep && $total_rep > 0) {
        $message = "✅ Тестирование завершено: $ok из $total_rep успешно.";
        $message_type = 'success';
    } else {
        $message = "⚠️ Тестирование завершено: $ok из $total_rep успешно. Проверь результаты ниже.";
        $message_type = 'error';
    }
    $_SESSION['report_ready'] = true;
            } else {
                $message = "❌ Ошибка при запуске Selenium. Проверьте консоль.";
                $message_type = 'error';
            }
        }
    } else {
        $message = "❌ Пока поддерживается только JSON файл.";
        $message_type = 'error';
    }
}

// Загрузка отчета (если есть)
$report = [];
$report_path = __DIR__ . '/uploads/report.json';
if (file_exists($report_path)) {
    $report = json_decode(file_get_contents($report_path), true);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Тестирование и отладка</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="admin-page">
    <div class="bg-animation"><span></span><span></span><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>🧪 Тестирование и отладка</h1>
                <p class="admin-subtitle">Автоматическое тестирование через Selenium</p>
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

        <!-- ФОРМА ЗАГРУЗКИ -->
        <div class="test-upload-block" style="background:#f8faff; padding:20px; border-radius:14px; border:2px dashed #e0e7ff; margin-bottom:20px;">
            <h3 style="margin-bottom:10px; color:#1e3c72;">1. Загрузите файл с тестовыми данными (JSON)</h3>
            <form method="POST" enctype="multipart/form-data" onsubmit="showLoading()">
    <input type="file" name="test_file" accept=".json" required style="margin-bottom:15px;">
    <button type="submit" class="btn" style="max-width:250px;" id="startBtn">▶ Запустить тесты</button>
</form>

<!-- Экран загрузки (скрыт по умолчанию) -->
<div id="loadingScreen" style="display: none; text-align: center; padding: 20px; background: #f8faff; border-radius: 14px; border: 2px dashed #4facfe; margin-top: 15px;">
    <div style="font-size: 40px; margin-bottom: 10px; animation: spin 2s linear infinite;">⚙️</div>
    <h3 style="color: #1e3c72; margin-bottom: 10px;">Идет тестирование...</h3>
    <p style="color: #64748b; font-size: 14px;">Selenium открывает браузер и проверяет данные. Пожалуйста, не закрывайте страницу. Это займет около 15-30 секунд.</p>
</div>

<style>
@keyframes spin { 100% { transform: rotate(360deg); } }
</style>

<script>
function showLoading() {
    document.getElementById('startBtn').disabled = true;
    document.getElementById('startBtn').innerText = 'Подождите...';
    document.getElementById('loadingScreen').style.display = 'block';
}
</script>
            <p style="font-size:12px; color:#64748b; margin-top:10px;">
                Формат JSON: <code>[{"login": "root", "password": "12345"}, ...]</code>
            </p>
        </div>

        <!-- РЕЗУЛЬТАТЫ -->
        <?php if (!empty($report)): ?>
            <h3 style="margin: 20px 0 10px; color:#1e3c72;">2. Результаты тестирования</h3>
            
            <div style="margin-bottom:15px;">
                <a href="uploads/report.json" download="selenium_report.json" class="btn-small btn-green">⬇ Скачать JSON-отчет</a>
            </div>

            <div class="table-wrapper">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Логин</th>
                            <th>Пароль</th>
                            <th>phpMyAdmin</th>
                            <th>Наш Сайт</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['login']) ?></strong></td>
                            <td><?= htmlspecialchars($row['password']) ?></td>
                            <td>
                                <?php if (strpos($row['phpmyadmin_status'], 'Успех') !== false): ?>
                                    <span class="status-badge status-active">✅ <?= htmlspecialchars($row['phpmyadmin_status']) ?></span>
                                <?php else: ?>
                                    <span class="status-badge status-blocked">❌ <?= htmlspecialchars($row['phpmyadmin_status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (strpos($row['site_status'], 'Успех') !== false): ?>
                                    <span class="status-badge status-active">✅ <?= htmlspecialchars($row['site_status']) ?></span>
                                <?php else: ?>
                                    <span class="status-badge status-blocked">❌ <?= htmlspecialchars($row['site_status']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>