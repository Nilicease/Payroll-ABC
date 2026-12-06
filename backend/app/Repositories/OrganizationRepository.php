<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Reads and writes department and position records.
 */
final class OrganizationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function departments(): array
    {
        return $this->pdo->query("
            SELECT id, department_name, descriptions, created_at
            FROM departments
            ORDER BY department_name, id
        ")->fetchAll();
    }

    public function positions(): array
    {
        return $this->pdo->query("
            SELECT p.id, p.position_name, p.department AS department_id,
                   d.department_name, p.created_at
            FROM positions p
            LEFT JOIN departments d ON d.id = p.department
            ORDER BY p.position_name, p.id
        ")->fetchAll();
    }

    public function departmentExists(int $departmentId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM departments WHERE id = ?");
        $stmt->execute([$departmentId]);
        return $stmt->fetchColumn() !== false;
    }

    public function departmentNameExists(string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM departments
            WHERE department_name = ? COLLATE NOCASE AND (? IS NULL OR id != ?)
        ");
        $stmt->execute([$name, $exceptId, $exceptId]);
        return $stmt->fetchColumn() !== false;
    }

    public function positionNameExists(string $name, ?int $departmentId, ?int $exceptId = null): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM positions
            WHERE position_name = ? COLLATE NOCASE
              AND (department = ? OR (department IS NULL AND ? IS NULL))
              AND (? IS NULL OR id != ?)
        ");
        $stmt->execute([$name, $departmentId, $departmentId, $exceptId, $exceptId]);
        return $stmt->fetchColumn() !== false;
    }

    public function createDepartment(string $name, ?string $description): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO departments (department_name, descriptions) VALUES (?, ?)
        ");
        $stmt->execute([$name, $description]);
        return (int) $this->pdo->lastInsertId();
    }

    public function createPosition(string $name, ?int $departmentId): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO positions (position_name, department) VALUES (?, ?)
        ");
        $stmt->execute([$name, $departmentId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateDepartment(int $id, string $name, ?string $description): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE departments SET department_name = ?, descriptions = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $description, $id]);
        if ($stmt->rowCount() > 0) return true;
        $exists = $this->pdo->prepare("SELECT 1 FROM departments WHERE id = ?");
        $exists->execute([$id]);
        return $exists->fetchColumn() !== false;
    }

    public function updatePosition(int $id, string $name, ?int $departmentId): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE positions SET position_name = ?, department = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $departmentId, $id]);
        if ($stmt->rowCount() > 0) return true;
        $exists = $this->pdo->prepare("SELECT 1 FROM positions WHERE id = ?");
        $exists->execute([$id]);
        return $exists->fetchColumn() !== false;
    }
}
