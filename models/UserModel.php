<?php
/**
 * СЛОЙ БД: пользователи.
 * Обёртки над хранимыми процедурами.
 */
class UserModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findByLogin(string $login): ?array
    {
        $stmt = $this->pdo->prepare("CALL sp_LoginUser(:login)");
        $stmt->execute([':login' => $login]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row ?: null;
    }

    public function recordFailedAttempt(string $login): ?array
    {
        $stmt = $this->pdo->prepare("CALL sp_RecordFailedAttempt(:login)");
        $stmt->execute([':login' => $login]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row ?: null;
    }

    public function resetAttempts(string $login): void
    {
        $stmt = $this->pdo->prepare("CALL sp_ResetFailedAttempts(:login)");
        $stmt->execute([':login' => $login]);
        $stmt->closeCursor();
    }
}