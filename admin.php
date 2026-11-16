<?php
session_start();
require 'db.php';

// === ЗАЩИТА: только sysadmin и admin ===
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['sysadmin', 'admin'])) {
    header("Location: login.php");
    exit;
}

$current_role = $_SESSION['role'];
$is_sysadmin  = ($current_role === 'sysadmin');

// === ОБРАБОТКА ДЕЙСТВИЙ ===
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action  = $_POST['action'];
    $user_id = (int)($_POST['user_id'] ?? 0);

    try {
        // --- БЛОКИРОВКА ---
        if ($action === 'block' && $user_id > 0) {
            $stmt = $pdo->prepare("SELECT role FROM user WHERE id = ?");
            $stmt->execute([$user_id]);
            $target = $stmt->fetch();

            if ($target && $target['role'] === 'sysadmin') {
                $message = "❌ Нельзя заблокировать системного администратора!";
                $message_type = 'error';
            } else {
                $stmt = $pdo->prepare("UPDATE user SET blocked = 'blocked' WHERE id = ?");
                $stmt->execute([$user_id]);
                $message = "✅ Пользователь заблокирован.";
                $message_type = 'success';
            }
        }

        // --- РАЗБЛОКИРОВКА (со сбросом попыток) ---
        elseif ($action === 'unblock' && $user_id > 0) {
            $stmt = $pdo->prepare("UPDATE user SET blocked = 'active', failed_attempts = 0 WHERE id = ?");
            $stmt->execute([$user_id]);
            $message = "✅ Пользователь разблокирован, попытки сброшены.";
            $message_type = 'success';
        }

        // --- СБРОСИТЬ ПОПЫТКИ (без разблокировки, если не заблокирован) ---
        elseif ($action === 'reset_attempts' && $user_id > 0) {
            $stmt = $pdo->prepare("UPDATE user SET failed_attempts = 0, blocked = 'active' WHERE id = ?");
            $stmt->execute([$user_id]);
            $message = "🔄 Попытки сброшены, пользователь разблокирован.";
            $message_type = 'success';
        }

        // --- УДАЛЕНИЕ (только sysadmin) ---
        elseif ($action === 'delete' && $user_id > 0 && $is_sysadmin) {
            $stmt = $pdo->prepare("DELETE FROM user WHERE id = ?");
            $stmt->execute([$user_id]);
            $message = "🗑️ Пользователь удалён.";
            $message_type = 'success';
        }

        // --- СМЕНА РОЛИ (только sysadmin) ---
        elseif ($action === 'change_role' && $user_id > 0 && $is_sysadmin) {
            $new_role = $_POST['new_role'] ?? '';
            $allowed  = ['sysadmin', 'admin', 'user', 'guest'];
            if (in_array($new_role, $allowed)) {
                $stmt = $pdo->prepare("UPDATE user SET role = ? WHERE id = ?");
                $stmt->execute([$new_role, $user_id]);
                $message = "✅ Роль изменена на «" . $new_role . "».";
                $message_type = 'success';
            }
        }
    } catch (PDOException $e) {
        $message = "Ошибка БД: " . $e->getMessage();
        $message_type = 'error';
    }
}

// === ФИЛЬТРЫ И ПОИСК ===
$filter_role   = $_GET['role']   ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
$search        = trim($_GET['search'] ?? '');

$where = [];
$params = [];

if (in_array($filter_role, ['sysadmin', 'admin', 'user', 'guest'])) {
    $where[] = "role = ?";
    $params[] = $filter_role;
}

if (in_array($filter_status, ['active', 'blocked'])) {
    $where[] = "blocked = ?";
    $params[] = $filter_status;
}

if ($search !== '') {
    $where[] = "(login LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql = "SELECT id, login, email, role, blocked, failed_attempts, password_created_at, agreement_accepted 
        FROM user";
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// === СТАТИСТИКА ===
$stats = $pdo->query("
    SELECT 
        COUNT(*) AS total,
        SUM(role = 'sysadmin') AS sysadmins,
        SUM(role = 'admin')    AS admins,
        SUM(role = 'user')     AS users,
        SUM(role = 'guest')    AS guests,
        SUM(blocked = 'blocked') AS blocked_count
    FROM user
")->fetch();

// === КОЛИЧЕСТВО НОВЫХ ЗАЯВОК ===
$new_requests = $pdo->query("SELECT COUNT(*) FROM unblock_requests WHERE status = 'new'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Админ-панель</title>
    <link rel="stylesheet" href="style.css">
    <script src="modal.js" defer></script>
</head>
<body class="admin-page">
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="admin-container">
        <!-- ШАПКА -->
        <div class="admin-header">
            <div>
                <h1>🛡️ Админ-панель</h1>
                <p class="admin-subtitle">
                    Вы вошли как <strong><?= htmlspecialchars($_SESSION['login']) ?></strong>
                    (<?= $is_sysadmin ? 'Системный администратор' : 'Администратор' ?>)
                </p>
            </div>
                        <div class="admin-header-actions">
                <a href="admin_create.php" class="btn-small btn-green">➕ Создать</a>
                
                <a href="admin_tables.php" class="btn-small btn-blue">🗄️ Таблицы</a>
                <a href="admin_requests.php" class="btn-small btn-blue">
                    📩 Заявки
                    <?php
                        $new_req = $pdo->query("SELECT COUNT(*) FROM unblock_requests WHERE status='new'")->fetchColumn();
                        if ($new_req > 0) echo "<span style='background:#ef4444;color:#fff;border-radius:10px;padding:2px 7px;font-size:11px;margin-left:4px;'>$new_req</span>";
                    ?>
                </a>
                <a href="notes.php" class="btn-small btn-blue" style="background: linear-gradient(135deg, #f59e0b, #d97706);">📝 Заметки</a>
<a href="admin_testing.php" class="btn-small btn-blue" style="background: linear-gradient(135deg, #a855f7, #9333ea);">🧪 Тестирование</a>
                <a href="admin_sysinfo.php" class="btn-small btn-blue" style="background: linear-gradient(135deg, #10b981, #059669);">🖥️ Мониторинг</a>
                <a href="admin_backup.php" class="btn-small btn-blue" style="background: linear-gradient(135deg, #0ea5e9, #0284c7);">💾 Бэкапы</a>
                <a href="dashboard.php" class="btn-small btn-gray">← В кабинет</a>
                <a href="logout.php" class="btn-small btn-red">Выйти</a>

            </div> <!-- ЗАКРЫВАЕМ БЛОК С КНОПКАМИ -->
        </div> <!-- ⬅️ ВОТ ЭТОТ ТЕГ ПОТЕРЯЛСЯ! ОН ЗАКРЫВАЕТ .admin-header -->

        <!-- СТАТИСТИКА -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?= $stats['total'] ?></div>
                <div class="stat-label">Всего</div>
            </div>
            <div class="stat-card stat-red">
                <div class="stat-value"><?= $stats['sysadmins'] ?></div>
                <div class="stat-label">Сисадминов</div>
            </div>
            <div class="stat-card stat-orange">
                <div class="stat-value"><?= $stats['admins'] ?></div>
                <div class="stat-label">Админов</div>
            </div>
            <div class="stat-card stat-blue">
                <div class="stat-value"><?= $stats['users'] ?></div>
                <div class="stat-label">Пользователей</div>
            </div>
            <div class="stat-card stat-purple">
                <div class="stat-value"><?= $stats['guests'] ?></div>
                <div class="stat-label">Гостей</div>
            </div>
            <div class="stat-card stat-dark">
                <div class="stat-value"><?= $stats['blocked_count'] ?></div>
                <div class="stat-label">Заблокировано</div>
            </div>
        </div>

        <!-- СООБЩЕНИЕ -->
        <?php if ($message): ?>
            <div class="message <?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <!-- ФИЛЬТРЫ -->
        <form class="filters" method="GET">
            <input type="text" name="search" placeholder="🔍 Поиск по логину или email"
                   value="<?= htmlspecialchars($search) ?>">

            <select name="role">
                <option value="all"      <?= $filter_role === 'all'      ? 'selected' : '' ?>>Все роли</option>
                <option value="sysadmin" <?= $filter_role === 'sysadmin' ? 'selected' : '' ?>>Сисадмины</option>
                <option value="admin"    <?= $filter_role === 'admin'    ? 'selected' : '' ?>>Админы</option>
                <option value="user"     <?= $filter_role === 'user'     ? 'selected' : '' ?>>Пользователи</option>
                <option value="guest"    <?= $filter_role === 'guest'    ? 'selected' : '' ?>>Гости</option>
            </select>

            <select name="status">
                <option value="all"     <?= $filter_status === 'all'     ? 'selected' : '' ?>>Все статусы</option>
                <option value="active"  <?= $filter_status === 'active'  ? 'selected' : '' ?>>Активные</option>
                <option value="blocked" <?= $filter_status === 'blocked' ? 'selected' : '' ?>>Заблокированные</option>
            </select>

            <button type="submit" class="btn-small btn-blue">Применить</button>
            <a href="admin.php" class="btn-small btn-gray">Сбросить</a>
        </form>

        <!-- ТАБЛИЦА -->
        <div class="table-wrapper">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Логин</th>
                        <th>Email</th>
                        <th>Роль</th>
                        <th>Статус</th>
                        <th>Попытки</th>
                        <th>Пароль создан</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="8" class="empty-row">Пользователи не найдены</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <tr class="<?= $u['blocked'] === 'blocked' ? 'row-blocked' : '' ?>">
                            <td><?= $u['id'] ?></td>
                            <td><strong><?= htmlspecialchars($u['login']) ?></strong></td>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td>
                                <span class="role-badge role-<?= $u['role'] ?>">
                                    <?php
                                        echo match($u['role']) {
                                            'sysadmin' => '🔥 Сисадмин',
                                            'admin'    => '⚙️ Админ',
                                            'user'     => '👤 Юзер',
                                            default    => '👋 Гость',
                                        };
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($u['blocked'] === 'blocked'): ?>
                                    <span class="status-badge status-blocked">🚫 Заблокирован</span>
                                <?php else: ?>
                                    <span class="status-badge status-active">✅ Активен</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:center;">
                                <?php if ((int)$u['failed_attempts'] > 0): ?>
                                    <span class="attempts-badge">
                                        ⚠️ <?= (int)$u['failed_attempts'] ?> / 3
                                    </span>
                                <?php else: ?>
                                    <span style="color:#94a3b8;">0</span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('d.m.Y H:i', strtotime($u['password_created_at'])) ?></td>
                            <td class="actions-cell">
                                <a href="admin_edit.php?id=<?= $u['id'] ?>" class="btn-icon btn-edit" title="Редактировать">✏️</a>
<button type="button" class="btn-icon btn-password" title="Сменить пароль"
        onclick="openChangePassword(<?= $u['id'] ?>, '<?= htmlspecialchars($u['login'], ENT_QUOTES) ?>')">🔑</button>

                                <?php if ($u['blocked'] === 'active'): ?>
                                    <form method="POST" style="display:inline;"
      onsubmit="return confirmForm(this);"
      data-confirm="Заблокировать пользователя «<?= htmlspecialchars($u['login']) ?>»?"
      data-confirm-type="danger">
                                        <input type="hidden" name="action" value="block">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn-icon btn-block" title="Заблокировать">🔒</button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" style="display:inline;"
      onsubmit="return confirmForm(this);"
      data-confirm="Разблокировать пользователя «<?= htmlspecialchars($u['login']) ?>»?"
      data-confirm-type="info">
                                        <input type="hidden" name="action" value="unblock">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn-icon btn-unblock" title="Разблокировать">🔓</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ((int)$u['failed_attempts'] > 0): ?>
                                    <form method="POST" style="display:inline;"
      onsubmit="return confirmForm(this);"
      data-confirm="Сбросить счётчик попыток у «<?= htmlspecialchars($u['login']) ?>»?"
      data-confirm-type="info">
                                        <input type="hidden" name="action" value="reset_attempts">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn-icon btn-reset" title="Сбросить попытки">🔄</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($is_sysadmin && $u['role'] !== 'sysadmin'): ?>
                                    <form method="POST" style="display:inline;"
      onsubmit="return confirmForm(this);"
      data-confirm="УДАЛИТЬ пользователя «<?= htmlspecialchars($u['login']) ?>»? Это действие необратимо!"
      data-confirm-type="danger">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn-icon btn-delete" title="Удалить">🗑️</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="admin-footer">
            Всего записей: <strong><?= count($users) ?></strong>
        </p>
    </div>
    <script>
function openChangePassword(userId, login) {
    showModal({
        icon: '🔑',
        title: 'Смена пароля',
        text: 'Введите новый пароль для пользователя «' + login + '»',
        type: 'info',
        showInput: true,
        inputPlaceholder: 'Новый пароль (мин. 6 символов)',
        inputType: 'password',
        onConfirm: (newPassword) => {
            if (!newPassword || newPassword.length < 6) {
                showModal({
                    icon: '⚠️',
                    title: 'Ошибка',
                    text: 'Пароль должен содержать минимум 6 символов.',
                    type: 'danger'
                });
                return;
            }
            const fd = new FormData();
            fd.append('user_id', userId);
            fd.append('password', newPassword);

            fetch('admin_change_password.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        showModal({
                            icon: '✅',
                            title: 'Готово!',
                            text: 'Пароль пользователя «' + login + '» успешно изменён.',
                            type: 'success',
                            onConfirm: () => location.reload()
                        });
                    } else {
                        showModal({
                            icon: '⚠️',
                            title: 'Ошибка',
                            text: data.error || 'Не удалось изменить пароль.',
                            type: 'danger'
                        });
                    }
                })
                .catch(() => {
                    showModal({
                        icon: '⚠️',
                        title: 'Ошибка сети',
                        text: 'Попробуйте позже.',
                        type: 'danger'
                    });
                });
        }
    });
}
</script>
</body>
</html>