<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Read-only queries used to build payroll and attendance reports.
 */
final class ReportRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function remittance(int $periodId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pd.code, pd.name, SUM(pd.amount_php) AS amount_php
            FROM payroll_deductions pd
            JOIN payroll_records pr ON pr.id = pd.payroll_record_id
            WHERE pr.period_id = ?
            GROUP BY pd.code, pd.name
            ORDER BY pd.code
        ");
        $stmt->execute([$periodId]);
        return $stmt->fetchAll();
    }

    public function attendance(?string $start, ?string $end): array
    {
        $sql = "
            SELECT ar.status, COUNT(*) AS record_count,
                   SUM(ar.worked_hours) AS worked_hours,
                   SUM(ar.overtime_hours) AS overtime_hours,
                   SUM(ar.tardiness_minutes) AS tardiness_minutes
            FROM attendance_records ar
        ";
        $params = [];
        if ($start !== null && $end !== null) {
            $sql .= " WHERE ar.attendance_date BETWEEN ? AND ?";
            $params = [$start, $end];
        }
        $sql .= " GROUP BY ar.status ORDER BY ar.status";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function attendanceDetails(?string $start, ?string $end): array
    {
        $sql = "
            SELECT ar.attendance_date, e.employee_number, e.first_name, e.middle_name,
                   e.last_name, COALESCE(d.department_name, 'Unassigned') AS department_name,
                   COALESCE(p.position_name, 'Unassigned') AS position_name,
                   COALESCE(at.name, 'Unassigned') AS attendance_type_name,
                   ar.status, ar.time_in, ar.time_out, ar.unpaid_break_minutes,
                   ar.worked_hours, ar.overtime_hours, ar.tardiness_minutes
            FROM attendance_records ar
            JOIN employees e ON e.id = ar.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN positions p ON p.id = e.position_id
            LEFT JOIN attendance_types at ON at.id = ar.attendance_type_id
        ";
        $params = [];
        if ($start !== null && $end !== null) {
            $sql .= " WHERE ar.attendance_date BETWEEN ? AND ?";
            $params = [$start, $end];
        }
        $sql .= " ORDER BY ar.attendance_date DESC, e.employee_number";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function departmentCost(int $periodId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT d.department_name, COUNT(pr.id) AS employee_count,
                   SUM(pr.gross_pay_php) AS gross_pay_php,
                   SUM(pr.net_pay_php) AS net_pay_php
            FROM payroll_records pr
            JOIN employees e ON e.id = pr.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            WHERE pr.period_id = ?
            GROUP BY d.id, d.department_name
            ORDER BY d.department_name
        ");
        $stmt->execute([$periodId]);
        return $stmt->fetchAll();
    }
}
