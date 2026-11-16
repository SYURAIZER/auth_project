 <?php
// db.php
// Включаем показ ошибок для отладки
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
// Часовой пояс системы (иначе date() даёт UTC и время бэкапов врёт на 7 часов)
date_default_timezone_set('Asia/Krasnoyarsk');
error_reporting(E_ALL);
// ... дальше идет ваш код подключения ...
$host = 'localhost';
$db   = 'project_nemkin';
$user = 'admin'; // Стандартный пользователь для локальных серверов
$pass = 'admin';     // Пароль по умолчанию пустой (в OpenServer может быть 'root')
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    throw new \PDOException($e->getMessage(), (int)$e->getCode());
}
?>
