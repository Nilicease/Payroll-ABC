<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Persistence operations for employee records.
 */
final class EmployeeRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function list(string $search = ''): array
    {
        if ($search === '') {
            return $this->pdo->query("SELECT * FROM employees ORDER BY employee_number")->fetchAll();
        }

        $stmt = $this->pdo->prepare("
            SELECT * FROM employees
            WHERE employee_number LIKE ? OR first_name LIKE ? OR last_name LIKE ?
            ORDER BY employee_number
        ");
        $term = "%{$search}%";
        $stmt->execute([$term, $term, $term]);
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO employees (
                employee_number, first_name, middle_name, last_name, email, phone, sex,
                birthday, civil_status, department_id, position_id, hire_date,
                employment_status, pay_type, base_rate_php, allowance_php
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
        ");
        $stmt->execute([
            $data['employee_number'], $data['first_name'], $data['middle_name'], $data['last_name'],
            $data['email'], $data['phone'], $data['sex'], $data['birthday'], $data['civil_status'],
            $data['department_id'], $data['position_id'], $data['hire_date'], $data['pay_type'],
            $data['base_rate_php'], $data['allowance_php'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function setStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE employees SET employment_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?
        ");
        $stmt->execute([$status, $id]);
        return $stmt->rowCount() > 0;
    }
}
