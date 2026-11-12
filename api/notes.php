<?php
/**
 * API эндпоинт: GET /api/notes
 * Возвращает список заметок в формате JSON.
 * 
 * Формат ответа:
 * [
 *   {
 *     "id": 1,
 *     "title_user": "Конференция ИТ - test_user1",
 *     "content": "Обсуждение новых технологий...",
 *     "formatted_date": "15.03.2027"
 *   },
 *   ...
 * ]
 */

// === ЗАГОЛОВКИ ===
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

// === ПРОВЕРКА МЕТОДА (400 Bad Request) ===
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(400);
    echo json_encode([
        'error' => 'Некорректный запрос. Поддерживается только метод GET.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// === ПОДКЛЮЧЕНИЕ К БД ===
try {
    require __DIR__ . '/../db.php';
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Ошибка подключения к базе данных'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// === ПРОВЕРКА ПАРАМЕТРОВ (400 Bad Request) ===
// Если передан id_user, он должен быть числом
if (isset($_GET['id_user']) && !ctype_digit((string)$_GET['id_user'])) {
    http_response_code(400);
    echo json_encode([
        'error' => 'Параметр id_user должен быть числом.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// === ОСНОВНОЙ ЗАПРОС ===
try {
    $sql = "SELECT 
                n.id, 
                n.title, 
                n.content, 
                n.created_at, 
                u.login
            FROM notes n
            JOIN `user` u ON n.id_user = u.id";

    $params = [];
    if (isset($_GET['id_user'])) {
        $sql .= " WHERE n.id_user = ?";
        $params[] = (int)$_GET['id_user'];
    }

    $sql .= " ORDER BY n.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // === ФОРМИРУЕМ ОТВЕТ ===
    $notes = [];
    foreach ($rows as $row) {
        $notes[] = [
            'id'             => (int)$row['id'],
            'title_user'     => $row['title'] . ' - ' . $row['login'],
            'content'        => $row['content'],
            'formatted_date' => date('d.m.Y', strtotime($row['created_at'])),
        ];
    }

    // Пустой массив — это 200 OK, не ошибка!
    http_response_code(200);
    echo json_encode($notes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Ошибка подключения к базе данных'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}