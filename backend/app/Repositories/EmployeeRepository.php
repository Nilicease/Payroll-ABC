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
            return $this->pdo->query("
                SELECT e.*, d.department_name, p.position_name
                FROM employees e
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN positions p ON p.id = e.position_id
                ORDER BY e.employee_number
            ")->fetchAll();
        }

        $stmt = $this->pdo->prepare("
            SELECT e.*, d.department_name, p.position_name
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN positions p ON p.id = e.position_id
            WHERE e.employee_number LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ?
            ORDER BY e.employee_number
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

    public function find(int $employeeId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM employees WHERE id = ?");
        $stmt->execute([$employeeId]);
        $employee = $stmt->fetch();
        return $employee ?: null;
    }

    public function updateDetails(int $employeeId, array $data): bool
    {
        $this->pdo->beginTransaction();
        try {
            $find = $this->pdo->prepare("SELECT account_user_id FROM employees WHERE id = ?");
            $find->execute([$employeeId]);
            $accountUserId = $find->fetchColumn();
            if ($accountUserId === false) {
                $this->pdo->rollBack();
                return false;
            }

            $linkedUsers = $this->pdo->prepare("
                SELECT id FROM users
                WHERE employee_id = ? OR id = ?
            ");
            $linkedUsers->execute([$employeeId, $accountUserId]);
            $userIds = $linkedUsers->fetchAll(PDO::FETCH_COLUMN);
            if ($userIds !== [] && $data['email'] === null) {
                throw new \RuntimeException('A linked employee account must keep an email address.');
            }

            $stmt = $this->pdo->prepare("
                UPDATE employees
                SET employee_number = ?, first_name = ?, middle_name = ?, last_name = ?,
                    email = ?, phone = ?, sex = ?, birthday = ?, civil_status = ?,
                    department_id = ?, position_id = ?, hire_date = ?,
                    employment_status = ?, pay_type = ?, base_rate_php = ?, allowance_php = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([
                $data['employee_number'],
                $data['first_name'],
                $data['middle_name'],
                $data['last_name'],
                $data['email'],
                $data['phone'],
                $data['sex'],
                $data['birthday'],
                $data['civil_status'],
                $data['department_id'],
                $data['position_id'],
                $data['hire_date'],
                $data['employment_status'],
                $data['pay_type'],
                $data['base_rate_php'],
                $data['allowance_php'],
                $employeeId,
            ]);
            if ($userIds !== []) {
                $updateUser = $this->pdo->prepare("
                    UPDATE users SET email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?
                ");
                foreach ($userIds as $userId) {
                    $updateUser->execute([$data['email'], $userId]);
                }
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function assignmentExists(?int $departmentId, ?int $positionId): bool
    {
        if ($departmentId !== null) {
            $department = $this->pdo->prepare("SELECT 1 FROM departments WHERE id = ?");
            $department->execute([$departmentId]);
            if ($department->fetchColumn() === false) {
                return false;
            }
        }

        if ($positionId !== null) {
            $position = $this->pdo->prepare("
                SELECT 1 FROM positions
                WHERE id = ?
                  AND (department = ? OR (department IS NULL AND ? IS NULL))
            ");
            $position->execute([$positionId, $departmentId, $departmentId]);
            return $position->fetchColumn() !== false;
        }
        return true;
    }

    public function compensation(int $employeeId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, pay_type, base_rate_php, allowance_php
            FROM employees WHERE id = ?
        ");
        $stmt->execute([$employeeId]);
        $employee = $stmt->fetch();
        return $employee ?: null;
    }

    public function updateCompensation(int $employeeId, string $payType, float $baseRate, float $allowance): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE employees
            SET pay_type = ?, base_rate_php = ?, allowance_php = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$payType, $baseRate, $allowance, $employeeId]);
        return $stmt->rowCount() > 0;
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
