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
