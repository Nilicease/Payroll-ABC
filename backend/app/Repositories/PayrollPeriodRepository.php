<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Persistence for period transitions and payslip reads.
 */
final class PayrollPeriodRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(string $name, string $type, string $start, string $end): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO payroll_periods (name, period_type, start_date, end_date) VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$name, $type, $start, $end]);
        return (int) $this->pdo->lastInsertId();
    }

    public function list(): array
    {
        return $this->pdo->query("SELECT * FROM payroll_periods ORDER BY start_date DESC")->fetchAll();
    }

    public function transition(int $periodId, string $from, string $to): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE payroll_periods
            SET status = ?, released_at = CASE WHEN ? = 'Released' THEN CURRENT_TIMESTAMP ELSE released_at END,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND status = ?
        ");
        $stmt->execute([$to, $to, $periodId, $from]);
        return $stmt->rowCount() > 0;
    }

    public function updateRecordStatuses(int $periodId, string $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE payroll_records SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE period_id = ?
        ");
        $stmt->execute([$status, $periodId]);
    }

    public function payslip(int $employeeId, int $periodId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT pr.*, pp.name, pp.start_date, pp.end_date,
                   e.employee_number, e.first_name, e.middle_name, e.last_name
            FROM payroll_records pr
            JOIN payroll_periods pp ON pp.id = pr.period_id
            JOIN employees e ON e.id = pr.employee_id
            WHERE pr.period_id = ? AND pr.employee_id = ?
        ");
        $stmt->execute([$periodId, $employeeId]);
        $record = $stmt->fetch();
        if (!$record) {
            return null;
        }

        $deductions = $this->pdo->prepare("
            SELECT code, name, amount_php
            FROM payroll_deductions WHERE payroll_record_id = ?
        ");
        $deductions->execute([$record['id']]);
        $record['deductions'] = $deductions->fetchAll();
        return $record;
    }
}
