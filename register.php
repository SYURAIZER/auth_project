<?php
session_start();
require 'db.php';
require 'captcha.php';

// === ГЕНЕРАЦИЯ КАПЧИ (если её ещё нет) ===
if (!isset($_SESSION['captcha'])) {
    $captcha = generateCaptcha();
    if ($captcha === null) {
        die("Ошибка: не найдены картинки для капчи.");
    }
    $_SESSION['captcha'] = $captcha;
}

// === ОБРАБОТКА ФОРМЫ ===
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login        = trim($_POST['login'] ?? '');
    $password     = $_POST['password'] ?? '';
    $email        = trim($_POST['email'] ?? '');
    $selected     = $_POST['captcha'] ?? [];
    $agreement_ok = isset($_POST['agreement']);
    $agreement    = $agreement_ok ? 'Принято' : 'Не принято';

    // === СЕРВЕРНАЯ ВАЛИДАЦИЯ ===
    $errors = [];
    if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $login)) {
        $errors[] = 'Логин: 3–50 символов (латиница, цифры, _)';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Пароль: минимум 6 символов';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errors[] = 'Некорректный email';
    }
    if (!$agreement_ok) {
        $errors[] = 'Необходимо принять пользовательское соглашение';
    }

    $correct = $_SESSION['captcha']['correct'];
    sort($selected);
    sort($correct);
    if ($selected !== $correct) {
        $errors[] = 'Капча решена неверно';
    }

    if ($errors) {
        $message = '❌ ' . implode(' • ', $errors);
        $message_type = 'error';
        unset($_SESSION['captcha']);
        $_SESSION['captcha'] = generateCaptcha();
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare("CALL sp_RegisterUser(:login, :password, :email, :captcha, :agreement, @result)");
            $stmt->execute([
                ':login'     => $login,
                ':password'  => $hashed_password,
                ':email'     => $email,
                ':captcha'   => implode(',', $selected),
                ':agreement' => $agreement
            ]);
            $result = $pdo->query("SELECT @result")->fetchColumn();

            if ($result === 'SUCCESS') {
                $message = "✅ Регистрация прошла успешно! Теперь вы можете войти.";
                $message_type = 'success';
            } else {
                $message = $result;
                $message_type = 'error';
            }
        } catch (PDOException $e) {
            $message = "Ошибка БД: " . $e->getMessage();
            $message_type = 'error';
        }
        unset($_SESSION['captcha']);
        $_SESSION['captcha'] = generateCaptcha();
    }
}

// Финальная проверка: капча всегда должна быть
if (!isset($_SESSION['captcha'])) {
    $_SESSION['captcha'] = generateCaptcha();
}
$captcha = $_SESSION['captcha'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Регистрация</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Анимированный фон -->
    <div class="bg-animation">
        <span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span>
        <span></span><span></span>
    </div>

    <div class="container">
        <h2>Регистрация</h2>
        <p class="subtitle">Создайте новый аккаунт</p>

        <?php if ($message): ?>
    <div class="notification <?= $message_type ?>">
        <div class="notif-icon"><?= $message_type === 'error' ? '⚠️' : '✅' ?></div>
        <div class="notif-body">
            <div class="notif-title"><?= $message_type === 'error' ? 'Ошибка' : 'Успех' ?></div>
            <div class="notif-text"><?= $message ?></div>
        </div>
    </div>
<?php endif; ?>

        <form method="POST" id="regForm">
            <div class="form-group">
                <label>Логин</label>
                <input type="text" name="login" placeholder="Введите логин" required>
            </div>

            <div class="form-group">
                <label>Пароль</label>
                <input type="password" name="password" placeholder="Введите пароль" required>
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" placeholder="example@mail.ru" required>
            </div>

            <!-- КАПЧА -->
            <div class="form-group">
                <p class="captcha-title">
                    🛡️ Выберите все картинки с: <strong><?= htmlspecialchars($captcha['task']) ?></strong>
                </p>
                <div class="captcha-grid">
                    <?php foreach ($captcha['images'] as $img): ?>
                        <div class="captcha-item"
                             data-value="<?= htmlspecialchars($img) ?>"
                             onclick="toggleCaptcha(this)">
                            <img src="<?= htmlspecialchars($img) ?>" alt="captcha">
                        </div>
                    <?php endforeach; ?>
                </div>
                <div id="captcha-inputs"></div>
            </div>

            <!-- СОГЛАШЕНИЕ -->
            <div class="checkbox-group">
                <!-- Галочка ИЗНАЧАЛЬНО ЗАБЛОКИРОВАНА -->
                <input type="checkbox" name="agreement" id="agreement" required disabled>
                <label for="agreement" style="margin:0; cursor:pointer;">
                    Я согласен с
                    <a href="#" class="agreement-link" onclick="openAgreement(event)">
                        пользовательским соглашением
                    </a>
                </label>
            </div>

            <button type="submit" class="btn">Зарегистрироваться</button>
        </form>

        <a href="login.php" class="link">Уже есть аккаунт? Войти</a>
    </div>

    <!-- МОДАЛЬНОЕ ОКНО СОГЛАШЕНИЯ -->
    <div class="modal-overlay" id="agreementModal">
        <div class="modal">
            <div class="modal-header">
                <h3>📜 Пользовательское соглашение</h3>
                <button class="modal-close" onclick="closeAgreement()">✕</button>
            </div>

            <div class="modal-body" id="agreementText">
                <h4>1. Общие положения</h4>
                <p>Настоящее Пользовательское соглашение (далее — Соглашение) регулирует отношения между Администрацией сайта и Пользователем при использовании сервиса регистрации и авторизации.</p>

                <h4>2. Термины и определения</h4>
                <p>Пользователь — физическое лицо, прошедшее процедуру регистрации и получившее доступ к функционалу сервиса.</p>
                <p>Администрация — уполномоченные лица, управляющие работой сервиса и обеспечивающие его функционирование.</p>

                <h4>3. Предмет соглашения</h4>
                <p>Администрация предоставляет Пользователю право использования сервиса на условиях, изложенных в настоящем Соглашении.</p>
                <p>Использование сервиса осуществляется на безвозмездной основе в учебных и демонстрационных целях.</p>

                <h4>4. Права и обязанности Пользователя</h4>
                <p>Пользователь обязуется:</p>
                <ul>
                    <li>Предоставлять достоверную информацию при регистрации;</li>
                    <li>Не использовать сервис в противоправных целях;</li>
                    <li>Не передавать свои учётные данные третьим лицам;</li>
                    <li>Соблюдать нормы действующего законодательства.</li>
                </ul>

                <h4>5. Права и обязанности Администрации</h4>
                <p>Администрация вправе:</p>
                <ul>
                    <li>Изменять условия настоящего Соглашения в одностороннем порядке;</li>
                    <li>Блокировать доступ Пользователя при нарушении условий Соглашения;</li>
                    <li>Осуществлять техническую поддержку сервиса.</li>
                </ul>

                <h4>6. Персональные данные</h4>
                <p>Пользователь даёт согласие на обработку своих персональных данных (логин, email, пароль в зашифрованном виде) в целях функционирования сервиса.</p>
                <p>Пароль хранится в виде необратимого хеша и не может быть восстановлен Администрацией.</p>

                <h4>7. Ответственность</h4>
                <p>Администрация не несёт ответственности за возможный ущерб, возникший в результате использования или невозможности использования сервиса.</p>

                <h4>8. Срок действия</h4>
                <p>Настоящее Соглашение вступает в силу с момента регистрации Пользователя и действует бессрочно.</p>

                <h4>9. Заключительные положения</h4>
                <p>Все споры, возникающие в связи с исполнением настоящего Соглашения, разрешаются путём переговоров.</p>
                <p>Регистрируясь на сервисе, Пользователь подтверждает, что ознакомился с условиями настоящего Соглашения и принимает их в полном объёме.</p>

                <p style="text-align: center; margin-top: 30px; color: #94a3b8;">
                    — Конец текста соглашения —
                </p>
            </div>

            <div class="modal-footer">
                <p class="scroll-hint" id="scrollHint">⬇️ Прокрутите текст до конца, чтобы принять соглашение</p>
                <button class="btn btn-agree" id="agreeBtn" onclick="acceptAgreement()" disabled>
                    Я прочитал(а) и согласен(на)
                </button>
            </div>
        </div>
    </div>

    <script>
        // === КАПЧА ===
        function toggleCaptcha(el) {
            el.classList.toggle('selected');
            const container = document.getElementById('captcha-inputs');
            container.innerHTML = '';
            document.querySelectorAll('.captcha-item.selected').forEach(item => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'captcha[]';
                input.value = item.dataset.value;
                container.appendChild(input);
            });
        }

        // === МОДАЛЬНОЕ ОКНО ===
        const modal = document.getElementById('agreementModal');
        const modalBody = document.getElementById('agreementText');
        const agreeBtn = document.getElementById('agreeBtn');
        const scrollHint = document.getElementById('scrollHint');
        const agreementCheckbox = document.getElementById('agreement');

        // Метка: пользователь уже прочитал соглашение (сохраняется на время сессии страницы)
        let agreementRead = false;

        function openAgreement(e) {
            e.preventDefault();
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
            
            // Если уже прочитано ранее — кнопка активна сразу
            if (agreementRead) {
                agreeBtn.disabled = false;
                scrollHint.style.display = 'none';
            } else {
                agreeBtn.disabled = true;
                scrollHint.style.display = 'block';
                modalBody.scrollTop = 0;
            }
        }

        function closeAgreement() {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }

        // Проверяем прокрутку до конца
        modalBody.addEventListener('scroll', function() {
            const scrolledToBottom = modalBody.scrollTop + modalBody.clientHeight >= modalBody.scrollHeight - 10;
            if (scrolledToBottom && !agreementRead) {
                agreeBtn.disabled = false;
                scrollHint.style.display = 'none';
            }
        });

        // Принятие соглашения
        function acceptAgreement() {
            agreementRead = true;               // Запоминаем, что прочитано
            agreementCheckbox.disabled = false; // Разблокируем чекбокс
            agreementCheckbox.checked = true;   // Автоматически ставим галочку
            closeAgreement();
        }

        // Закрытие при клике вне окна
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeAgreement();
        });

        // Закрытие по Esc
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) closeAgreement();
        });

        // Защита: если пользователь каким-то образом снял галочку — разрешаем поставить снова
        // (но disabled остаётся снят только если соглашение прочитано)
        document.querySelector('form').addEventListener('submit', function(e) {
            if (!agreementCheckbox.checked) {
                e.preventDefault();
                alert('Пожалуйста, подтвердите согласие с пользовательским соглашением.');
            }
        });
    </script>
</body>
</html>