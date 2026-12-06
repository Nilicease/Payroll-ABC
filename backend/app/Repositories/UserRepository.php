<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Reads and writes account records; password policy belongs to the service.
 */
final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id, email, password, role, status FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id, email, password, role, status FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function activeAdministratorCount(): int
    {
        return (int) $this->pdo->query("
            SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'
        ")->fetchColumn();
    }

    public function employeeId(int $userId): ?int
    {
        $stmt = $this->pdo->prepare("SELECT employee_id FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $employeeId = $stmt->fetchColumn();
        return $employeeId === false || $employeeId === null ? null : (int) $employeeId;
    }

    public function profile(int $userId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.email, u.role, u.status,
                   COALESCE(u.employee_id, e.id) AS employee_id,
                   e.employee_number, e.first_name, e.middle_name, e.last_name,
                   e.phone, e.sex, e.birthday, e.civil_status
            FROM users u
            LEFT JOIN employees e ON e.id = u.employee_id OR e.account_user_id = u.id
            WHERE u.id = ?
        ");
        $stmt->execute([$userId]);
        $profile = $stmt->fetch();
        return $profile ?: null;
    }

    public function updateProfile(int $userId, array $data): bool
    {
        $this->pdo->beginTransaction();
        try {
            $profile = $this->profile($userId);
            if ($profile === null) {
                $this->pdo->rollBack();
                return false;
            }
            $updateUser = $this->pdo->prepare("
                UPDATE users SET email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?
            ");
            $updateUser->execute([$data['email'], $userId]);
            if ($profile['employee_id'] !== null) {
                if ($data['employee'] === null) {
                    $this->pdo->rollBack();
                    throw new \RuntimeException('Employee profile details are required.');
                }
                $employee = $this->pdo->prepare("
                    UPDATE employees
                    SET email = ?, first_name = ?, middle_name = ?, last_name = ?,
                        phone = ?, sex = ?, birthday = ?, civil_status = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $employee->execute([
                    $data['email'],
                    $data['employee']['first_name'],
                    $data['employee']['middle_name'],
                    $data['employee']['last_name'],
                    $data['employee']['phone'],
                    $data['employee']['sex'],
                    $data['employee']['birthday'],
                    $data['employee']['civil_status'],
                    $profile['employee_id'],
                ]);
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

    public function list(): array
    {
        return $this->pdo->query("
            SELECT u.id, u.email, u.role, u.status, u.created_at,
                   u.employee_id, e.employee_number
            FROM users u
            LEFT JOIN employees e ON e.id = u.employee_id
            ORDER BY u.id
        ")->fetchAll();
    }

    public function availableEmployees(): array
    {
        return $this->pdo->query("
            SELECT e.id, e.employee_number, e.first_name, e.middle_name, e.last_name, e.email
            FROM employees e
            WHERE e.email IS NOT NULL AND TRIM(e.email) != ''
              AND e.account_user_id IS NULL
              AND NOT EXISTS (SELECT 1 FROM users u WHERE u.employee_id = e.id)
            ORDER BY e.employee_number
        ")->fetchAll();
    }

    public function unlinkedEmployees(): array
    {
        return $this->pdo->query("
            SELECT e.id, e.employee_number, e.first_name, e.middle_name, e.last_name
            FROM employees e
            WHERE e.account_user_id IS NULL
              AND NOT EXISTS (SELECT 1 FROM users u WHERE u.employee_id = e.id)
            ORDER BY e.employee_number
        ")->fetchAll();
    }

    public function employeeForAccountByNumber(string $employeeNumber): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT e.id, e.employee_number, e.email
            FROM employees e
            WHERE e.employee_number = ? AND e.email IS NOT NULL AND TRIM(e.email) != ''
              AND e.account_user_id IS NULL
              AND NOT EXISTS (SELECT 1 FROM users u WHERE u.employee_id = e.id)
        ");
        $stmt->execute([$employeeNumber]);
        $employee = $stmt->fetch();
        return $employee ?: null;
    }

    public function linkEmployeeAccount(int $userId, string $employeeNumber): array
    {
        $this->pdo->beginTransaction();
        try {
            $accountQuery = $this->pdo->prepare("
                SELECT role, employee_id FROM users WHERE id = ?
            ");
            $accountQuery->execute([$userId]);
            $account = $accountQuery->fetch();
            if (!$account || $account['role'] !== 'employee') {
                throw new \RuntimeException('Choose an employee login to link.');
            }
            if ($account['employee_id'] !== null) {
                throw new \RuntimeException('This employee login is already linked.');
            }

            $employeeQuery = $this->pdo->prepare("
                SELECT id, employee_number
                FROM employees e
                WHERE e.employee_number = ?
                  AND e.account_user_id IS NULL
                  AND NOT EXISTS (SELECT 1 FROM users u WHERE u.employee_id = e.id)
            ");
            $employeeQuery->execute([$employeeNumber]);
            $employee = $employeeQuery->fetch();
            if (!$employee) {
                throw new \RuntimeException('That employee number is unavailable for linking.');
            }

            $linkAccount = $this->pdo->prepare("
                UPDATE users
                SET employee_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND role = 'employee' AND employee_id IS NULL
            ");
            $linkAccount->execute([(int) $employee['id'], $userId]);
            if ($linkAccount->rowCount() !== 1) {
                throw new \RuntimeException('The employee login could not be linked.');
            }

            $linkEmployee = $this->pdo->prepare("
                UPDATE employees
                SET account_user_id = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND account_user_id IS NULL
            ");
            $linkEmployee->execute([$userId, (int) $employee['id']]);
            if ($linkEmployee->rowCount() !== 1) {
                throw new \RuntimeException('The employee record is already linked to an account.');
            }

            $this->pdo->commit();
            return $employee;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function create(string $email, string $passwordHash, string $role, ?int $employeeId = null): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO users (email, password, role, employee_id) VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$email, $passwordHash, $role, $employeeId]);
            $userId = (int) $this->pdo->lastInsertId();
            if ($employeeId !== null) {
                $link = $this->pdo->prepare("
                    UPDATE employees SET account_user_id = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND account_user_id IS NULL
                ");
                $link->execute([$userId, $employeeId]);
                if ($link->rowCount() !== 1) {
                    throw new \RuntimeException('Employee is already linked to an account.');
                }
            }
            $this->pdo->commit();
            return $userId;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function setStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE users SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $id]);
        return $stmt->rowCount() > 0;
    }

    public function deactivateAccount(int $id, int $actorId): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE users
            SET status = 'inactive', updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND id != ? AND status = 'active'
              AND (
                  role != 'admin'
                  OR (SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active') > 1
              )
        ");
        $stmt->execute([$id, $actorId]);
        return $stmt->rowCount() > 0;
    }

    public function updatePasswordHash(int $id, string $passwordHash): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE users SET password = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND status = 'active'
        ");
        $stmt->execute([$passwordHash, $id]);
        return $stmt->rowCount() > 0;
    }
}
