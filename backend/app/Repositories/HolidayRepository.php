<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Stores the locally maintained annual holiday calendar and classifications.
 */
final class HolidayRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function list(): array
    {
        return $this->pdo->query("
            SELECT id, name, holiday_date, holiday_type, multiplier_basis_points, active
            FROM holidays
            ORDER BY holiday_date
        ")->fetchAll();
    }

    public function create(string $name, string $date, string $type, int $multiplierBasisPoints): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO holidays (name, holiday_date, holiday_type, multiplier_basis_points)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$name, $date, $type, $multiplierBasisPoints]);
        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, holiday_date, holiday_type, multiplier_basis_points, active
            FROM holidays
            WHERE id = ?
        ");
        $stmt->execute([$id]);
        $holiday = $stmt->fetch();
        return $holiday ?: null;
    }

    public function update(
        int $id,
        string $name,
        string $date,
        string $type,
        int $multiplierBasisPoints,
        bool $active
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE holidays
            SET name = ?, holiday_date = ?, holiday_type = ?, multiplier_basis_points = ?,
                active = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$name, $date, $type, $multiplierBasisPoints, $active ? 1 : 0, $id]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        return $this->find($id) !== null;
    }

    public function updateMultiplier(int $id, int $multiplierBasisPoints): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE holidays
            SET multiplier_basis_points = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$multiplierBasisPoints, $id]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        $exists = $this->pdo->prepare("SELECT 1 FROM holidays WHERE id = ?");
        $exists->execute([$id]);
        return $exists->fetchColumn() !== false;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM holidays WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
