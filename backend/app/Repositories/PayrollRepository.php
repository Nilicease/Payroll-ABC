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
            SELECT ar.attendance_date, ar.started_at, ar.ended_at, ar.break_started_at,
                   ar.break_ended_at, ar.unpaid_break_minutes, ar.is_rest_day,
                   ar.status, ar.worked_hours, ar.overtime_hours,
                   at.pays_when_unworked AS work_type_pays_when_unworked
            FROM attendance_records ar
            LEFT JOIN attendance_types at ON at.id = ar.attendance_type_id
            WHERE ar.employee_id = ? AND ar.attendance_date BETWEEN date(?, '-1 day') AND ?
            ORDER BY ar.started_at, ar.id
        ");
        $stmt->execute([$employeeId, $startDate, $endDate]);
        return $stmt->fetchAll();
    }

    public function activeDeductionSchedules(): array
    {
        return $this->pdo->query("
            SELECT code, name, rate_basis_points, monthly_cap_php
            FROM deductions
            WHERE active = 1
            ORDER BY id
        ")->fetchAll();
    }

    public function taxBrackets(): array
    {
        return $this->pdo->query("
            SELECT upper_bound_php, marginal_rate_basis_points
            FROM payroll_tax_brackets
            ORDER BY sort_order
        ")->fetchAll();
    }

    public function holidays(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT holiday_date, holiday_type, multiplier_basis_points
            FROM holidays
            WHERE active = 1 AND holiday_date BETWEEN ? AND ?
            ORDER BY holiday_date
        ");
        $stmt->execute([$startDate, $endDate]);
        return array_map(static function (array $holiday): array {
            $holiday['multiplier'] = (int) $holiday['multiplier_basis_points'] / 10000;
            return $holiday;
        }, $stmt->fetchAll());
    }

    public function payrollSettings(): array
    {
        $settings = [];
        foreach ($this->pdo->query("SELECT setting_key, setting_value FROM payroll_settings") as $row) {
            $settings[$row['setting_key']] = (float) $row['setting_value'];
        }
        foreach ($this->pdo->query("
            SELECT setting_key, basis_points
            FROM payroll_percentage_settings
        ") as $row) {
            $key = $row['setting_key'] === 'overtime_multiplier'
                ? 'overtime_multiplier'
                : 'night_shift_differential_rate';
            $settings[$key] = (int) $row['basis_points'] / 10000;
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

    public function markProcessed(int $periodId): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE payroll_periods
            SET processed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND status IN ('Pending', 'Processed')
        ");
        $stmt->execute([$periodId]);
        return $stmt->rowCount() > 0;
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
        $records = $stmt->fetchAll();
        if ($records === []) {
            return [];
        }
        $recordIds = array_column($records, 'id');
        $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
        $deductions = $this->pdo->prepare("
            SELECT payroll_record_id, code, name, amount_php
            FROM payroll_deductions
            WHERE payroll_record_id IN ({$placeholders})
            ORDER BY id
        ");
        $deductions->execute($recordIds);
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
