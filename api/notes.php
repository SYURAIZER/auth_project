<?php
/**
 * СЛОЙ СЕРВЕРА: API заметок.
 * Валидация → вызов модели → JSON. Никакого SQL и HTML.
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

// Проверка метода
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(400);
    echo json_encode(['error' => 'Поддерживается только GET'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Проверка параметра
if (isset($_GET['id_user']) && !ctype_digit((string)$_GET['id_user'])) {
    http_response_code(400);
    echo json_encode(['error' => 'id_user должен быть числом'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require __DIR__ . '/../db.php';
    require __DIR__ . '/../models/NoteModel.php';

    $model = new NoteModel($pdo);

    // Вызов модели вместо SQL
    $rows = isset($_GET['id_user'])
        ? $model->getByUser((int)$_GET['id_user'])
        : $model->getAll();

    // Форматирование для клиента
    $notes = [];
    foreach ($rows as $row) {
        $notes[] = [
            'id'             => (int)$row['id'],
            'title_user'     => $row['title'] . ' - ' . $row['login'],
            'content'        => $row['content'],
            'formatted_date' => date('d.m.Y', strtotime($row['created_at'])),
        ];
    }

    http_response_code(200);
    echo json_encode($notes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка сервера'], JSON_UNESCAPED_UNICODE);
}