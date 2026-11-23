<?php
/**
 * СЛОЙ БД: работа с заметками.
 * Только SQL. Никакого HTML, $_POST, $_SESSION.
 */
class NoteModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Все заметки с логинами авторов
     */
    public function getAll(): array
    {
        $sql = "SELECT n.id, n.title, n.content, n.created_at, u.login
                FROM notes n
                JOIN `user` u ON n.id_user = u.id
                ORDER BY n.created_at DESC";
        return $this->pdo->query($sql)->fetchAll();
    }

    /**
     * Заметки одного пользователя
     */
    public function getByUser(int $userId): array
    {
        $sql = "SELECT n.id, n.title, n.content, n.created_at, u.login
                FROM notes n
                JOIN `user` u ON n.id_user = u.id
                WHERE n.id_user = ?
                ORDER BY n.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}