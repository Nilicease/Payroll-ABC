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
            SELECT id, name, holiday_date, holiday_type, multiplier, active
            FROM holidays
            ORDER BY holiday_date
        ")->fetchAll();
    }

    public function create(string $name, string $date, string $type, float $multiplier): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO holidays (name, holiday_date, holiday_type, multiplier)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$name, $date, $type, $multiplier]);
        return (int) $this->pdo->lastInsertId();
    }
}
