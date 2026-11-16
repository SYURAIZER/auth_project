<?php
session_start();
require 'db.php';
require 'captcha.php';

// === ГЕНЕРАЦИЯ КАПЧИ-ПАЗЛА ===
if (!isset($_SESSION['puzzle'])) {
    $puzzle = generatePuzzleCaptcha();
    if (!$puzzle) die("Ошибка: не найдены картинки для пазла в images/puzzle/");
    $_SESSION['puzzle'] = $puzzle;
}

$message = '';
$message_type = '';
$message_title = '';
$blocked_user = null;
$show_sidebar = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- Открыть панель связи с админом ---
    if (isset($_POST['open_contact'])) {
        $blocked_user = [
            'id'    => (int)($_POST['blocked_id'] ?? 0),
            'login' => $_POST['blocked_login'] ?? '',
            'email' => $_POST['blocked_email'] ?? '',
        ];
        $show_sidebar = true;
    } else {
        $login    = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';
        $pieces   = $_POST['pieces'] ?? []; // порядок фрагментов

        // === СНАЧАЛА ПОЛУЧАЕМ ПОЛЬЗОВАТЕЛЯ ИЗ БАЗЫ ===
$stmt = $pdo->prepare("CALL sp_LoginUser(:login)");
$stmt->execute([':login' => $login]);
$user = $stmt->fetch();
$stmt->closeCursor();

// === ТЕПЕРЬ ПРОВЕРЯЕМ ПАЗЛ ===
$correct = $_SESSION['puzzle']['correct'];
$puzzle_ok = (array_values($pieces) == $correct);

// 🚀 Обход капчи ТОЛЬКО на тестовом сервере (порт 8000)
$is_test_server = (($_SERVER['SERVER_PORT'] ?? '') === '8000');
if ($is_test_server && $user && !empty($user['is_test'])) {
    $puzzle_ok = true;
}

        // Пользователь уже заблокирован в БД?
        if ($user && $user['blocked'] === 'blocked') {
            $blocked_user = $user;
        } else {
            $auth_ok = false;

            if ($user && password_verify($password, $user['password'])) {
                $auth_ok = true;
            }

            // ===== ВСЁ ОК =====
            if ($puzzle_ok && $auth_ok) {
                $resetStmt = $pdo->prepare("CALL sp_ResetFailedAttempts(:login)");
$resetStmt->execute([':login' => $login]);
$resetStmt->closeCursor();
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['login']   = $user['login'];
                $_SESSION['role']    = $user['role'];
                $_SESSION['success_message'] = "Вы успешно авторизовались";
                header("Location: dashboard.php");
                exit;
            }

            // ===== ЧТО-ТО НЕ ТАК =====
            // Считаем попытку как неудачную (пароль ИЛИ пазл)
            if ($user) {
                $stmt = $pdo->prepare("CALL sp_RecordFailedAttempt(:login)");
$stmt->execute([':login' => $login]);
$result = $stmt->fetch();
$stmt->closeCursor();   // ← ЭТА СТРОКА ОБЯЗАТЕЛЬНА!

                if ($result['blocked'] === 'blocked') {
                    // Заблокировали
                    $blocked_user = $user;
                    $blocked_user['failed_attempts'] = $result['attempts'];
                } else {
                    $remaining = max(0, 3 - (int)$result['attempts']);
$message_title = "Ошибка авторизации";

// Для сисадмина — показываем особое сообщение (он не блокируется)
if ($user['role'] === 'sysadmin') {
    if (!$puzzle_ok) {
        $message = "Пазл собран неверно. Попробуйте ещё раз.";
    } else {
        $message = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные";
    }
} else {
    if (!$puzzle_ok) {
        $message = "Пазл собран неверно. Осталось попыток: <strong>$remaining</strong>";
    } else {
        $message = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные. Осталось попыток: <strong>$remaining</strong>";
    }
}
$message_type = 'error';
                }
            } else {
                // Пользователя нет — ошибка без увеличения счётчика
                $message_title = "Ошибка авторизации";
                $message = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные";
                $message_type = 'error';
            }
        }
    }

    // Перегенерируем пазл после неудачи
    if (!$show_sidebar) {
        unset($_SESSION['puzzle']);
        $_SESSION['puzzle'] = generatePuzzleCaptcha();
    }
}

if (!isset($_SESSION['puzzle'])) {
    $_SESSION['puzzle'] = generatePuzzleCaptcha();
}
$puzzle = $_SESSION['puzzle'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Вход</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
    </div>

    <div class="container">
        <h2>Авторизация</h2>

        <?php if ($blocked_user): ?>

            <div class="blocked-screen">
                <div class="blocked-icon">🚫</div>
                <h3>Вы заблокированы. Обратитесь к администратору</h3>
                <p>Ваш аккаунт <strong><?= htmlspecialchars($blocked_user['login']) ?></strong>
                    заблокирован после 3-х неудачных попыток.</p>
                <p>Чтобы восстановить доступ — свяжитесь с администратором.</p>

                <form method="POST" style="margin-top: 20px;">
                    <input type="hidden" name="open_contact" value="1">
                    <input type="hidden" name="blocked_id" value="<?= (int)$blocked_user['id'] ?>">
                    <input type="hidden" name="blocked_login" value="<?= htmlspecialchars($blocked_user['login']) ?>">
                    <input type="hidden" name="blocked_email" value="<?= htmlspecialchars($blocked_user['email']) ?>">
                    <button type="submit" class="btn">📩 Связаться с администратором</button>
                </form>

                <a href="login.php" class="link">← Вернуться</a>
            </div>

        <?php else: ?>

            <p class="subtitle">Войдите в свой аккаунт</p>

            <?php if ($message): ?>
                <div class="notification <?= $message_type ?>">
                    <div class="notif-icon"><?= $message_type === 'error' ? '⚠️' : 'ℹ️' ?></div>
                    <div class="notif-body">
                        <div class="notif-title"><?= htmlspecialchars($message_title ?: 'Уведомление') ?></div>
                        <div class="notif-text"><?= $message ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <div class="form-group">
                    <label>Логин *</label>
                    <input type="text" name="login" placeholder="Введите логин" required
                           value="<?= htmlspecialchars($_POST['login'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>Пароль *</label>
                    <input type="password" name="password" placeholder="Введите пароль" required>
                </div>

                <!-- ===== ПАЗЛ-КАПЧА ===== -->
                <div class="form-group">
                    <p class="captcha-title">
                        🧩 Соберите картинку — перетащите фрагменты в правильном порядке
                    </p>

                <div class="puzzle-wrap">
    <div class="puzzle-board puzzle-board-full" id="puzzleBoard">
        <?php foreach ($puzzle['shuffled'] as $idx => $piece_id): ?>
            <div class="puzzle-piece"
                 draggable="true"
                 data-piece="<?= $piece_id ?>"
                 data-pos="<?= $idx ?>"
                 style="background-image: url('<?= htmlspecialchars($puzzle['image']) ?>');
                        background-position: <?= ($piece_id % 2) * 100 ?>% <?= (int)($piece_id / 2) * 100 ?>%;">
            </div>
        <?php endforeach; ?>
    </div>
</div>

                    <!-- Скрытые input'ы с текущим порядком фрагментов -->
                    <div id="puzzleOrder"></div>
                </div>

                <button type="submit" class="btn">Войти</button>
            </form>

            <a href="register.php" class="link">Нет аккаунта? Зарегистрироваться</a>

        <?php endif; ?>
    </div>

    <!-- ===== БОКОВАЯ ПАНЕЛЬ СВЯЗИ С АДМИНОМ ===== -->
    <div class="sidebar-overlay <?= $show_sidebar ? 'active' : '' ?>" id="sidebarOverlay">
        <div class="sidebar">
            <div class="sidebar-header">
                <h3>📩 Связаться с администратором</h3>
                <button class="sidebar-close" onclick="closeSidebar()">✕</button>
            </div>

            <div class="sidebar-body">
                <div id="contactFormBlock">
                    <p style="color:#64748b; font-size:13px; margin-bottom:20px;">
                        Опишите ситуацию — администратор получит вашу заявку и свяжется с вами.
                    </p>

                    <div class="form-group">
                        <label>Ваш логин</label>
                        <input type="text" id="c_login" value="<?= htmlspecialchars($blocked_user['login'] ?? '') ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Ваш email</label>
                        <input type="email" id="c_email" value="<?= htmlspecialchars($blocked_user['email'] ?? '') ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Сообщение</label>
                        <textarea id="c_message" rows="5" placeholder="Опишите проблему..." required></textarea>
                    </div>

                    <input type="hidden" id="c_user_id" value="<?= (int)($blocked_user['id'] ?? 0) ?>">

                    <button class="btn" onclick="submitContact()">Отправить заявку</button>
                </div>

                <div id="contactSuccessBlock" style="display:none; text-align:center; padding: 30px 0;">
                    <div style="font-size: 60px; margin-bottom: 15px;">✅</div>
                    <h3 style="color:#059669; margin-bottom: 10px;">Заявка отправлена!</h3>
                    <p style="color:#64748b;">Администратор получил вашу заявку и скоро свяжется с вами.</p>
                    <a href="login.php" class="link" style="margin-top:20px;">← Вернуться ко входу</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ===== ПАЗЛ (Drag & Drop) =====
        const board = document.getElementById('puzzleBoard');
        if (board) {
            let dragged = null;

            board.querySelectorAll('.puzzle-piece').forEach(piece => {
                piece.addEventListener('dragstart', e => {
                    dragged = piece;
                    setTimeout(() => piece.style.opacity = '0.4', 0);
                });
                piece.addEventListener('dragend', () => {
                    dragged.style.opacity = '1';
                    updateOrder();
                });
                piece.addEventListener('dragover', e => e.preventDefault());
                piece.addEventListener('drop', e => {
                    e.preventDefault();
                    if (!dragged || dragged === piece) return;
                    // Меняем местами фрагменты через обмен background-позиций
                    swapPieces(dragged, piece);
                });
            });

            // Для мобильных: клик = поменять местами с предыдущим выделенным
            let selected = null;
            board.querySelectorAll('.puzzle-piece').forEach(piece => {
                piece.addEventListener('click', () => {
                    if (!selected) {
                        selected = piece;
                        piece.classList.add('puzzle-selected');
                    } else if (selected === piece) {
                        piece.classList.remove('puzzle-selected');
                        selected = null;
                    } else {
                        swapPieces(selected, piece);
                        selected.classList.remove('puzzle-selected');
                        selected = null;
                    }
                });
            });
        }

        function swapPieces(a, b) {
            const ap = a.style.backgroundPosition;
            const bp = b.style.backgroundPosition;
            const ad = a.dataset.piece;
            const bd = b.dataset.piece;
            a.style.backgroundPosition = bp;
            b.style.backgroundPosition = ap;
            a.dataset.piece = bd;
            b.dataset.piece = ad;
            updateOrder();
        }

        function updateOrder() {
            const container = document.getElementById('puzzleOrder');
            if (!container) return;
            container.innerHTML = '';
            document.querySelectorAll('.puzzle-piece').forEach(piece => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'pieces[]';
                input.value = piece.dataset.piece;
                container.appendChild(input);
            });
        }
        updateOrder();

        // ===== SIDEBAR =====
        function closeSidebar() {
            document.getElementById('sidebarOverlay').classList.remove('active');
            window.location.href = 'login.php';
        }
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') closeSidebar();
        });
        document.getElementById('sidebarOverlay').addEventListener('click', function(e) {
            if (e.target === this) closeSidebar();
        });

        // ===== ОТПРАВКА ЗАЯВКИ =====
        function submitContact() {
            const userId  = document.getElementById('c_user_id').value;
            const login   = document.getElementById('c_login').value;
            const email   = document.getElementById('c_email').value;
            const message = document.getElementById('c_message').value.trim();

            if (!message) { alert('Пожалуйста, напишите сообщение.'); return; }

            const fd = new FormData();
            fd.append('user_id', userId);
            fd.append('login', login);
            fd.append('email', email);
            fd.append('message', message);

            fetch('contact_save.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('contactFormBlock').style.display = 'none';
                        document.getElementById('contactSuccessBlock').style.display = 'block';
                    } else {
                        alert('Ошибка: ' + (data.error || 'не удалось отправить'));
                    }
                })
                .catch(() => alert('Сетевая ошибка. Попробуйте позже.'));
        }
    </script>
</body>
</html>