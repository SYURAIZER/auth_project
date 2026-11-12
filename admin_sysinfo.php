<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'sysadmin') {
    header("Location: login.php");
    exit;
}

// БД (загружается 1 раз)
$db_stats = [];
try {
    $stmt = $pdo->query("SELECT COUNT(*) AS table_count, ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.TABLES WHERE table_schema = 'project_nemkin'");
    $db_stats['summary'] = $stmt->fetch();
    $stmt = $pdo->query("SELECT table_name, table_rows, ROUND((data_length + index_length) / 1024, 2) AS size_kb FROM information_schema.TABLES WHERE table_schema = 'project_nemkin' ORDER BY (data_length + index_length) DESC");
    $db_stats['tables'] = $stmt->fetchAll();
} catch (PDOException $e) { $db_stats['error'] = $e->getMessage(); }
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мониторинг сервера</title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js?v=4" defer></script>
    <style>
        .live-dot { display: inline-block; width: 10px; height: 10px; background: #10b981; border-radius: 50%; margin-right: 5px; animation: pulse 1.5s infinite; }
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(16, 185, 129, 0); } 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
        .stat-card { cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(30, 60, 114, 0.15); }
    </style>
</head>
<body class="admin-page">
    <div class="bg-animation"><span></span><span></span><span></span><span></span></div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>🖥️ Мониторинг сервера</h1>
                <p class="admin-subtitle"><span class="live-dot"></span> Данные обновляются в реальном времени</p>
            </div>
            <div class="admin-header-actions">
                <a href="admin.php" class="btn-small btn-gray">← К админ-панели</a>
            </div>
        </div>

        <!-- Сетка -->
        <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 30px;">
            
            <div class="stat-card" onclick="showDetails('cpu')">
                <div class="stat-label">🔥 Загрузка CPU</div>
                <div class="stat-value" id="val-cpu">...</div>
                <div class="progress-bar"><div id="bar-cpu" style="width:0%; background:#ef4444;"></div></div>
            </div>

            <div class="stat-card" onclick="showDetails('cores')">
                <div class="stat-label">🧠 Ядра CPU</div>
                <div class="stat-value"><span id="val-cores-phys">...</span> <small style="font-size:14px;">физ.</small></div>
                <div style="font-size:12px; color:#64748b; margin-top:5px;"><span id="val-cores-log">...</span> логических</div>
            </div>

            <div class="stat-card" onclick="showDetails('ram')">
                <div class="stat-label">💭 Оперативная память</div>
                <div class="stat-value"><span id="val-ram-used">...</span> <small style="font-size:14px;">/ <span id="val-ram-total">...</span> ГБ</small></div>
                <div class="progress-bar"><div id="bar-ram" style="width:0%; background:#3b82f6;"></div></div>
            </div>

            <div class="stat-card" onclick="showDetails('processes')">
                <div class="stat-label">⚙️ Процессы</div>
                <div class="stat-value" id="val-processes">...</div>
            </div>

            <div class="stat-card" onclick="showDetails('disk')">
                <div class="stat-label">💾 Жесткий диск</div>
                <div class="stat-value"><span id="val-disk-free">...</span> <small style="font-size:14px;">ГБ своб.</small></div>
                <div class="progress-bar"><div id="bar-disk" style="width:0%; background:#4facfe;"></div></div>
            </div>

            <div class="stat-card" onclick="showDetails('net')">
                <div class="stat-label">🌐 Скорость сети</div>
                <div class="stat-value" style="color:#10b981;"><span id="val-net">...</span> <small style="font-size:14px;">Мбит/с</small></div>
            </div>

            <!-- НОВЫЕ КАРТОЧКИ СКОРОСТИ -->
            <div class="stat-card" onclick="showDetails('site_speed')">
                <div class="stat-label">⚡ Скорость сайта</div>
                <div class="stat-value" style="color:#f59e0b;" id="val-site-speed">...</div>
                <div style="font-size:12px; color:#64748b;">задержка (мс)</div>
            </div>

            <div class="stat-card" onclick="showDetails('db_speed')">
                <div class="stat-label">🗄️ Скорость БД</div>
                <div class="stat-value" style="color:#8b5cf6;" id="val-db-speed">...</div>
                <div style="font-size:12px; color:#64748b;">задержка (мс)</div>
            </div>

            <div class="stat-card stat-blue" onclick="showDetails('max_users')">
                <div class="stat-label">👥 Вместимость</div>
                <div class="stat-value">~<span id="val-max-users">...</span></div>
                <div style="font-size:12px; color:#64748b;">одновременных юзеров</div>
            </div>
            
            <div class="stat-card" onclick="showDetails('system')">
                <div class="stat-label">⏱️ Uptime / ОС</div>
                <div class="stat-value" style="font-size:16px;" id="val-uptime">...</div>
                <div style="font-size:12px; color:#64748b;" id="val-os">...</div>
            </div>
        </div>

        <!-- БД (без изменений) -->
        <h2 style="color: #1e3c72; margin-bottom: 15px;">🗄️ База данных (project_nemkin)</h2>
        <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 20px;">
            <div class="stat-card stat-purple">
                <div class="stat-value"><?= $db_stats['summary']['table_count'] ?? 0 ?></div>
                <div class="stat-label">Всего таблиц</div>
            </div>
            <div class="stat-card stat-blue">
                <div class="stat-value"><?= $db_stats['summary']['size_mb'] ?? 0 ?> МБ</div>
                <div class="stat-label">Общий размер БД</div>
            </div>
        </div>
        <div class="table-wrapper">
            <table class="admin-table">
                <thead><tr><th>Имя таблицы</th><th>Строк</th><th>Размер</th></tr></thead>
                <tbody>
                    <?php foreach ($db_stats['tables'] ?? [] as $t): ?>
                        <tr><td><strong><?= htmlspecialchars($t['table_name']) ?></strong></td><td><?= $t['table_rows'] ?? '0' ?></td><td><?= $t['size_kb'] ?> КБ</td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        let currentData = {};

        function updateStats() {
            fetch('api/sys_stats.php')
                .then(r => r.json())
                .then(data => {
                    if (data.status !== 'success') return;
                    currentData = data;

                    document.getElementById('val-cpu').innerText = data.cpu.percent + '%';
                    document.getElementById('bar-cpu').style.width = data.cpu.percent + '%';
                    document.getElementById('val-cores-phys').innerText = data.cpu.cores_phys;
                    document.getElementById('val-cores-log').innerText = data.cpu.cores_log;
                    
                    document.getElementById('val-ram-used').innerText = data.ram.used;
                    document.getElementById('val-ram-total').innerText = data.ram.total;
                    document.getElementById('bar-ram').style.width = data.ram.percent + '%';

                    document.getElementById('val-processes').innerText = data.processes;
                    document.getElementById('val-disk-free').innerText = data.disk.free;
                    document.getElementById('bar-disk').style.width = data.disk.percent + '%';
                    document.getElementById('val-net').innerText = data.network.download;
                    
                    // Новые метрики
                    document.getElementById('val-site-speed').innerText = data.site_speed + ' мс';
                    document.getElementById('val-db-speed').innerText = data.db_speed + ' мс';

                    document.getElementById('val-max-users').innerText = data.max_users;
                    document.getElementById('val-uptime').innerText = data.uptime;
                    document.getElementById('val-os').innerText = data.os.name;
                })
                .catch(console.error);
        }

        function showDetails(type) {
            let title = "";
            let html = "<table class='admin-table' style='width:100%; font-size:14px;'>";

            if (type === 'cpu') {
                title = "🔥 Процессор";
                html += `<tr><td><strong>Модель</strong></td><td>${currentData.cpu.name}</td></tr>`;
                html += `<tr><td><strong>Частота</strong></td><td>${currentData.cpu.freq}</td></tr>`;
                html += `<tr><td><strong>Загрузка</strong></td><td style="color:#ef4444; font-weight:bold;">${currentData.cpu.percent}%</td></tr>`;
            } 
            else if (type === 'cores') {
                title = "🧠 Ядра процессора";
                html += `<tr><td><strong>Физических</strong></td><td>${currentData.cpu.cores_phys}</td></tr>`;
                html += `<tr><td><strong>Логических</strong></td><td>${currentData.cpu.cores_log}</td></tr>`;
            }
            else if (type === 'ram') {
                title = "💭 Оперативная память";
                html += `<tr><td><strong>Всего</strong></td><td>${currentData.ram.total} ГБ</td></tr>`;
                html += `<tr><td><strong>Использовано</strong></td><td>${currentData.ram.used} ГБ (${currentData.ram.percent}%)</td></tr>`;
                html += `<tr><td><strong>Свободно</strong></td><td>${currentData.ram.free} ГБ</td></tr>`;
            }
            else if (type === 'processes') {
                title = "⚙️ Процессы";
                html += `<tr><td><strong>Активных</strong></td><td>${currentData.processes}</td></tr>`;
            }
            else if (type === 'disk') {
                title = "💾 Жесткий диск";
                html += `<tr><td><strong>Всего</strong></td><td>${currentData.disk.total} ГБ</td></tr>`;
                html += `<tr><td><strong>Свободно</strong></td><td>${currentData.disk.free} ГБ</td></tr>`;
                html += `<tr><td><strong>Заполнено</strong></td><td>${currentData.disk.percent}%</td></tr>`;
            }
            else if (type === 'net') {
                title = "🌐 Сеть";
                html += `<tr><td><strong>Скачивание</strong></td><td>${currentData.network.download} Мбит/с</td></tr>`;
                html += `<tr><td><strong>Отправлено</strong></td><td>${currentData.network.sent_mb} МБ</td></tr>`;
                html += `<tr><td><strong>Получено</strong></td><td>${currentData.network.recv_mb} МБ</td></tr>`;
            }
            else if (type === 'site_speed') {
                title = "⚡ Скорость ответа сайта";
                html += `<tr><td><strong>Время ответа</strong></td><td style="color:#f59e0b; font-weight:bold; font-size:18px;">${currentData.site_speed} мс</td></tr>`;
                html += `<tr><td colspan='2' style='color:#64748b; font-size:12px;'>Время, за которое главная страница (login.php) отдает ответ браузеру.</td></tr>`;
            }
            else if (type === 'db_speed') {
                title = "🗄️ Скорость Базы Данных";
                html += `<tr><td><strong>Время запроса</strong></td><td style="color:#8b5cf6; font-weight:bold; font-size:18px;">${currentData.db_speed} мс</td></tr>`;
                html += `<tr><td colspan='2' style='color:#64748b; font-size:12px;'>Время выполнения простого запроса SELECT 1 к базе данных.</td></tr>`;
            }
            else if (type === 'max_users') {
                title = "👥 Расчет вместимости (Узкое место)";
                html += `<tr><td><strong>Итоговая оценка</strong></td><td style="font-size:20px; color:#3b82f6; font-weight:bold;">~${currentData.max_users} чел.</td></tr>`;
                html += `<tr><td colspan='2'><hr style='border:0; border-top:1px solid #e2e8f0; margin:10px 0;'></td></tr>`;
                html += `<tr><td>По RAM (50МБ/чел):</td><td>${currentData.capacity_details.ram} чел.</td></tr>`;
                html += `<tr><td>По CPU (10чел/ядро):</td><td>${currentData.capacity_details.cpu} чел.</td></tr>`;
                html += `<tr><td>По Диску (5МБ/чел):</td><td>${currentData.capacity_details.disk} чел.</td></tr>`;
                html += `<tr><td colspan='2' style='color:#ef4444; font-size:12px; margin-top:10px;'>Итог берется по наименьшему значению (узкому месту).</td></tr>`;
            }
            else if (type === 'system') {
                title = "🖥️ Система";
                html += `<tr><td><strong>ОС</strong></td><td>${currentData.os.name} (${currentData.os.arch})</td></tr>`;
                html += `<tr><td><strong>Uptime</strong></td><td>${currentData.uptime}</td></tr>`;
                html += `<tr><td><strong>Load Avg</strong></td><td>${currentData.load_avg}</td></tr>`;
            }

            html += "</table>";

            showModal({ icon: 'ℹ️', title: title, text: html, isHtml: true, type: 'info' });
        }

        updateStats();
        setInterval(updateStats, 5000);
    </script>
</body>
</html>