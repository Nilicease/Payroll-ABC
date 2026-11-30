<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Contains SQL for payroll records; calculation rules stay in PayrollCalculationService.
 */
final class PayrollRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findPeriod(int $periodId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM payroll_periods WHERE id = ?");
        $stmt->execute([$periodId]);
        $period = $stmt->fetch();
        return $period ?: null;
    }

    public function activeEmployees(): array
    {
        return $this->pdo->query("
            SELECT * FROM employees
            WHERE employment_status = 'active'
            ORDER BY employee_number
        ")->fetchAll();
    }

    public function attendanceForEmployee(int $employeeId, string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT attendance_date, started_at, ended_at, break_started_at, break_ended_at,
                   unpaid_break_minutes, is_rest_day,
                   worked_hours, overtime_hours
            FROM attendance_records
            WHERE employee_id = ? AND attendance_date BETWEEN date(?, '-1 day') AND ?
            ORDER BY started_at, id
        ");
        $stmt->execute([$employeeId, $startDate, $endDate]);
        return $stmt->fetchAll();
    }

    public function activeDeductionSchedules(): array
    {
        return $this->pdo->query("
            SELECT code, name, amount_php
            FROM deductions
            WHERE active = 1
            ORDER BY id
        ")->fetchAll();
    }

    public function holidays(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT holiday_date, holiday_type, multiplier
            FROM holidays
            WHERE active = 1 AND holiday_date BETWEEN ? AND ?
            ORDER BY holiday_date
        ");
        $stmt->execute([$startDate, $endDate]);
        return $stmt->fetchAll();
    }

    public function payrollSettings(): array
    {
        $settings = [];
        foreach ($this->pdo->query("SELECT setting_key, setting_value FROM payroll_settings") as $row) {
            $settings[$row['setting_key']] = (float) $row['setting_value'];
        }
        return $settings;
    }

    public function saveRecord(int $periodId, int $employeeId, array $calculation): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO payroll_records (
                period_id, employee_id, basic_pay_php, overtime_pay_php,
                allowance_php, gross_pay_php, total_deductions_php,
                net_pay_php, holiday_premium_php, night_shift_differential_php,
                rest_day_premium_php
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(period_id, employee_id) DO UPDATE SET
                basic_pay_php = excluded.basic_pay_php,
                overtime_pay_php = excluded.overtime_pay_php,
                allowance_php = excluded.allowance_php,
                gross_pay_php = excluded.gross_pay_php,
                total_deductions_php = excluded.total_deductions_php,
                net_pay_php = excluded.net_pay_php,
                holiday_premium_php = excluded.holiday_premium_php,
                night_shift_differential_php = excluded.night_shift_differential_php,
                rest_day_premium_php = excluded.rest_day_premium_php,
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            $periodId,
            $employeeId,
            $calculation['basic_pay_php'],
            $calculation['overtime_pay_php'],
            $calculation['allowance_php'],
            $calculation['gross_pay_php'],
            $calculation['total_deductions_php'],
            $calculation['net_pay_php'],
            $calculation['holiday_premium_php'],
            $calculation['night_shift_differential_php'],
            $calculation['rest_day_premium_php'],
        ]);

        $find = $this->pdo->prepare("SELECT id FROM payroll_records WHERE period_id = ? AND employee_id = ?");
        $find->execute([$periodId, $employeeId]);
        $recordId = (int) $find->fetchColumn();

        $this->pdo->prepare("DELETE FROM payroll_deductions WHERE payroll_record_id = ?")->execute([$recordId]);
        $insertDeduction = $this->pdo->prepare("
            INSERT INTO payroll_deductions (payroll_record_id, code, name, amount_php)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($calculation['deductions'] as $deduction) {
            $insertDeduction->execute([
                $recordId,
                $deduction['code'],
                $deduction['name'],
                $deduction['amount_php'],
            ]);
        }

        return $recordId;
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function register(int $periodId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pr.*, e.employee_number, e.first_name, e.last_name
            FROM payroll_records pr
            JOIN employees e ON e.id = pr.employee_id
            WHERE pr.period_id = ?
            ORDER BY e.employee_number
        ");
        $stmt->execute([$periodId]);
        return $stmt->fetchAll();
    }
}
