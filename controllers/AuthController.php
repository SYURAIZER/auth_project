<?php
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../captcha.php';

/**
 * СЛОЙ СЕРВЕРА: логика авторизации.
 * Никакого HTML и никакого SQL.
 */
class AuthController
{
    private UserModel $users;

    public function __construct(PDO $pdo)
    {
        $this->users = new UserModel($pdo);
    }

    public function handle(): array
    {
        // Пазл создаётся один раз на сессию
        if (!isset($_SESSION['puzzle'])) {
            $_SESSION['puzzle'] = generatePuzzleCaptcha();
            if (!$_SESSION['puzzle']) {
                die("Ошибка: не найдены картинки для пазла в images/puzzle/");
            }
        }

        $data = [
            'message'       => '',
            'message_type'  => '',
            'message_title' => '',
            'blocked_user'  => null,
            'show_sidebar'  => false,
            'old_login'     => '',
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            // --- Открыть панель связи с админом ---
            if (isset($_POST['open_contact'])) {
                $data['blocked_user'] = [
                    'id'    => (int)($_POST['blocked_id'] ?? 0),
                    'login' => $_POST['blocked_login'] ?? '',
                    'email' => $_POST['blocked_email'] ?? '',
                ];
                $data['show_sidebar'] = true;

            } else {
                $login    = trim($_POST['login'] ?? '');
                $password = $_POST['password'] ?? '';
                $pieces   = $_POST['pieces'] ?? [];

                $data['old_login'] = $login;

                // SQL ушёл в модель
                $user = $this->users->findByLogin($login);

                // === ПРОВЕРКА ПАЗЛА ===
                $correct   = $_SESSION['puzzle']['correct'];
                $puzzle_ok = (array_values($pieces) == $correct);

                // Обход капчи ТОЛЬКО на тестовом сервере (порт 8000)
                $is_test_server = (($_SERVER['SERVER_PORT'] ?? '') === '8000');
                if ($is_test_server && $user && !empty($user['is_test'])) {
                    $puzzle_ok = true;
                }

                // Пользователь уже заблокирован в БД?
                if ($user && $user['blocked'] === 'blocked') {
                    $data['blocked_user'] = $user;

                } else {
                    $auth_ok = false;
                    if ($user && password_verify($password, $user['password'])) {
                        $auth_ok = true;
                    }

                    // ===== ВСЁ ОК =====
                    if ($puzzle_ok && $auth_ok) {
                        $this->users->resetAttempts($login);

                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['login']   = $user['login'];
                        $_SESSION['role']    = $user['role'];
                        $_SESSION['success_message'] = "Вы успешно авторизовались";

                        header("Location: dashboard.php");
                        exit;
                    }

                    // ===== ЧТО-ТО НЕ ТАК =====
                    if ($user) {
                        $result = $this->users->recordFailedAttempt($login);

                        if ($result && $result['blocked'] === 'blocked') {
                            $data['blocked_user'] = $user;
                            $data['blocked_user']['failed_attempts'] = $result['attempts'];
                        } else {
                            $remaining = max(0, 3 - (int)($result['attempts'] ?? 0));
                            $data['message_title'] = "Ошибка авторизации";

                            if ($user['role'] === 'sysadmin') {
                                if (!$puzzle_ok) {
                                    $data['message'] = "Пазл собран неверно. Попробуйте ещё раз.";
                                } else {
                                    $data['message'] = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные";
                                }
                            } else {
                                if (!$puzzle_ok) {
                                    $data['message'] = "Пазл собран неверно. Осталось попыток: <strong>$remaining</strong>";
                                } else {
                                    $data['message'] = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные. Осталось попыток: <strong>$remaining</strong>";
                                }
                            }
                            $data['message_type'] = 'error';
                        }
                    } else {
                        // Пользователя нет — счётчик не увеличиваем
                        $data['message_title'] = "Ошибка авторизации";
                        $data['message'] = "Вы ввели неверный логин или пароль. Пожалуйста проверьте ещё раз введенные данные";
                        $data['message_type'] = 'error';
                    }
                }
            }

            // Новый пазл после неудачи
            if (!$data['show_sidebar']) {
                unset($_SESSION['puzzle']);
                $_SESSION['puzzle'] = generatePuzzleCaptcha();
            }
        }

        if (!isset($_SESSION['puzzle'])) {
            $_SESSION['puzzle'] = generatePuzzleCaptcha();
        }

        $data['puzzle'] = $_SESSION['puzzle'];
        return $data;
    }
}