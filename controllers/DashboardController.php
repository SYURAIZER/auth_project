<?php
/**
 * СЛОЙ СЕРВЕРА: личный кабинет.
 * Модель не нужна — данных из БД здесь нет, всё в сессии.
 */
class DashboardController
{
    public function handle(): array
    {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit;
        }

        $success = $_SESSION['success_message'] ?? '';
        unset($_SESSION['success_message']);

        $role = $_SESSION['role'] ?? 'guest';

        return [
            'login'      => $_SESSION['login'] ?? '',
            'role'       => $role,
            'success'    => $success,
            'is_admin'   => in_array($role, ['sysadmin', 'admin'], true),
            'role_class' => match($role) {
                'sysadmin' => 'role-sysadmin',
                'admin'    => 'role-admin',
                'user'     => 'role-user',
                default    => 'role-guest'
            },
            'role_label' => match($role) {
                'sysadmin' => '🔥 Системный администратор',
                'admin'    => '⚙️ Администратор',
                'user'     => '👤 Пользователь',
                default    => '👋 Гость'
            },
        ];
    }
}