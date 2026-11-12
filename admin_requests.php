<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$message = '';
$message_type = '';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $req_id = (int)($_POST['req_id'] ?? 0);

    if ($_POST['action'] === 'resolve' && $req_id > 0) {
        $stmt = $pdo->prepare("UPDATE unblock_requests SET status = 'resolved' WHERE id = ?");
        $stmt->execute([$req_id]);
        $message = "✅ Заявка помечена как решённая.";
        $message_type = 'success';
    }

    if ($_POST['action'] === 'unblock_and_resolve' && $req_id > 0) {
        // Разблокируем пользователя и закрываем заявку
        $stmt = $pdo->prepare("SELECT user_id FROM unblock_requests WHERE id = ?");
        $stmt->execute([$req_id]);
        $uid = $stmt->fetchColumn();

        if ($uid) {
            $pdo->prepare("UPDATE user SET blocked = 'active', failed_attempts = 0 WHERE id = ?")->execute([$uid]);
            $pdo->prepare("UPDATE unblock_requests SET status = 'resolved' WHERE id = ?")->execute([$req_id]);
            $message = "✅ Пользователь разблокирован, заявка закрыта.";
            $message_type = 'success';
        }
    }
}

// Загрузка заявок
$filter = $_GET['filter'] ?? 'new';
$sql = "SELECT * FROM unblock_requests";
if ($filter !== 'all') {
    $sql .= " WHERE status = ?";
}
$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($filter === 'all' ? [] : [$filter]);
$requests = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Заявки на разблокировку</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="admin-container">
        <div class="admin-header">
            <div>
                <h1>📩 Заявки на разблокировку</h1>
                <p class="admin-subtitle">Сообщения от заблокированных пользователей</p>
            </div>
            <div class="admin-header-actions">
                <a href="admin.php" class="btn-small btn-gray">← К админ-панели</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="message <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="filters">
            <a href="?filter=new" class="btn-small <?= $filter === 'new' ? 'btn-blue' : 'btn-gray' ?>">🆕 Новые</a>
            <a href="?filter=resolved" class="btn-small <?= $filter === 'resolved' ? 'btn-blue' : 'btn-gray' ?>">✅ Решённые</a>
            <a href="?filter=all" class="btn-small <?= $filter === 'all' ? 'btn-blue' : 'btn-gray' ?>">📋 Все</a>
        </div>

        <?php if (empty($requests)): ?>
            <div class="empty-row" style="padding: 40px; text-align: center; color: #94a3b8;">
                Заявок пока нет
            </div>
        <?php else: ?>
            <div class="requests-grid">
                <?php foreach ($requests as $r): ?>
                    <div class="request-card <?= $r['status'] === 'resolved' ? 'request-resolved' : '' ?>">
                        <div class="request-header">
                            <div>
                                <strong><?= htmlspecialchars($r['user_login']) ?></strong>
                                <span style="color:#94a3b8; font-size:12px;">(ID: <?= $r['user_id'] ?>)</span>
                            </div>
                            <div>
                                <?php if ($r['status'] === 'new'): ?>
                                    <span class="status-badge status-blocked">🆕 Новая</span>
                                <?php else: ?>
                                    <span class="status-badge status-active">✅ Решена</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="request-email">📧 <?= htmlspecialchars($r['user_email']) ?></div>
                        <div class="request-date">🕒 <?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></div>

                        <div class="request-message">
                            <?= nl2br(htmlspecialchars($r['message'])) ?>
                        </div>

                        <?php if ($r['status'] === 'new'): ?>
                            <div class="request-actions">
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="req_id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="action" value="unblock_and_resolve">
                                    <button class="btn-small btn-blue">🔓 Разблокировать</button>
                                </form>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="req_id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="action" value="resolve">
                                    <button class="btn-small btn-gray">✔️ Только закрыть</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>