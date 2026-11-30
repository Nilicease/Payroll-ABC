<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Reads and writes account records; password policy belongs to the service.
 */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id, email, password, role, status FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function employeeId(int $userId): ?int
    {
        $stmt = $this->pdo->prepare("SELECT employee_id FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $employeeId = $stmt->fetchColumn();
        return $employeeId === false || $employeeId === null ? null : (int) $employeeId;
    }

    public function list(): array
    {
        return $this->pdo->query("
            SELECT id, email, role, status, created_at
            FROM users
            ORDER BY id
        ")->fetchAll();
    }

    public function create(string $email, string $passwordHash, string $role): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO users (email, password, role) VALUES (?, ?, ?)");
        $stmt->execute([$email, $passwordHash, $role]);
        return (int) $this->pdo->lastInsertId();
    }

    public function setStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $id]);
        return $stmt->rowCount() > 0;
    }
}
