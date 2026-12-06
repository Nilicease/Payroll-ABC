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
        return $this->pdo->query("
            SELECT pp.id, pp.name, pp.period_type, pp.start_date, pp.end_date,
                   CASE
                       WHEN pp.status = 'Pending'
                            AND (pp.processed_at IS NOT NULL OR COUNT(pr.id) > 0)
                       THEN 'Processed'
                       ELSE pp.status
                   END AS status,
                   pp.processed_at, pp.released_at, pp.created_at, pp.updated_at,
                   COUNT(pr.id) AS record_count
            FROM payroll_periods pp
            LEFT JOIN payroll_records pr ON pr.period_id = pp.id
            GROUP BY pp.id
            ORDER BY pp.start_date DESC
        ")->fetchAll();
    }

    public function listForEmployee(int $employeeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT pp.id, pp.name, pp.period_type, pp.start_date, pp.end_date, pp.status
            FROM payroll_periods pp
            JOIN payroll_records pr ON pr.period_id = pp.id
            WHERE pr.employee_id = ?
            ORDER BY pp.start_date DESC
        ");
        $stmt->execute([$employeeId]);
        return $stmt->fetchAll();
    }

    public function delete(int $periodId, bool $allowProcessed): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $find = $this->pdo->prepare("SELECT * FROM payroll_periods WHERE id = ?");
            $find->execute([$periodId]);
            $period = $find->fetch();
            if (!$period) {
                $this->pdo->rollBack();
                return null;
            }

            $count = $this->pdo->prepare("SELECT COUNT(*) FROM payroll_records WHERE period_id = ?");
            $count->execute([$periodId]);
            $recordCount = (int) $count->fetchColumn();
            if (!$allowProcessed && (
                $period['status'] !== 'Pending'
                || $period['processed_at'] !== null
                || $recordCount > 0
            )) {
                $this->pdo->rollBack();
                return $period + ['record_count' => $recordCount, 'deletion_blocked' => true];
            }

            $deleteRecords = $this->pdo->prepare("DELETE FROM payroll_records WHERE period_id = ?");
            $deleteRecords->execute([$periodId]);
            $deletePeriod = $this->pdo->prepare("DELETE FROM payroll_periods WHERE id = ?");
            $deletePeriod->execute([$periodId]);
            $this->pdo->commit();
            return $period + ['record_count' => $recordCount, 'deletion_blocked' => false];
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function transition(int $periodId, string $from, string $to): bool
    {
        $processedCondition = $to === 'Approved' ? ' AND processed_at IS NOT NULL' : '';
        $stmt = $this->pdo->prepare("
            UPDATE payroll_periods
            SET status = ?, released_at = CASE WHEN ? = 'Released' THEN CURRENT_TIMESTAMP ELSE released_at END,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND status = ?{$processedCondition}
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

    public function payslipsForPeriod(int $periodId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pr.*, pp.name, pp.start_date, pp.end_date,
                   e.employee_number, e.first_name, e.middle_name, e.last_name
            FROM payroll_records pr
            JOIN payroll_periods pp ON pp.id = pr.period_id
            JOIN employees e ON e.id = pr.employee_id
            WHERE pr.period_id = ?
            ORDER BY e.employee_number
        ");
        $stmt->execute([$periodId]);
        $records = $stmt->fetchAll();
        if ($records === []) {
            return [];
        }

        $ids = array_column($records, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $deductions = $this->pdo->prepare("
            SELECT payroll_record_id, code, name, amount_php
            FROM payroll_deductions
            WHERE payroll_record_id IN ({$placeholders})
            ORDER BY id
        ");
        $deductions->execute($ids);
        $byRecord = [];
        foreach ($deductions->fetchAll() as $deduction) {
            $byRecord[$deduction['payroll_record_id']][] = [
                'code' => $deduction['code'],
                'name' => $deduction['name'],
                'amount_php' => $deduction['amount_php'],
            ];
        }
        foreach ($records as &$record) {
            $record['deductions'] = $byRecord[$record['id']] ?? [];
        }
        unset($record);
        return $records;
    }
}
