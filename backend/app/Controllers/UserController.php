<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\UserRepository;

/**
 * HTTP endpoints for administrator-managed accounts.
 */
final class UserController
{
    public function __construct(
        private UserRepository $users,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function list(): string
    {
        if ($this->access->userFor(['admin']) === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        return ApiResponse::json('success', 'Users retrieved.', ['users' => $this->users->list()]);
    }

    public function availableEmployees(): string
    {
        if ($this->access->userFor(['admin']) === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        return ApiResponse::json('success', 'Available employees retrieved.', [
            'employees' => $this->users->availableEmployees(),
        ]);
    }

    public function unlinkedEmployees(): string
    {
        if ($this->access->userFor(['admin']) === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        return ApiResponse::json('success', 'Unlinked employees retrieved.', [
            'employees' => $this->users->unlinkedEmployees(),
        ]);
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }

        $password = (string) ($input['password'] ?? '');
        $role = (string) ($input['role'] ?? 'employee');
        $employeeId = null;
        $employeeNumber = null;
        if ($role === 'employee') {
            $employeeNumber = trim((string) ($input['employee_number'] ?? ''));
            if ($employeeNumber === '') {
                return ApiResponse::json(
                    'error',
                    'An EMP number is required to create an employee account.',
                    [],
                    ['employee_number']
                );
            }
            $employee = $this->users->employeeForAccountByNumber($employeeNumber);
            if ($employee === null) {
                return ApiResponse::json(
                    'error',
                    'That EMP number needs a unique email address and must not already have an account.',
                    [],
                    ['employee_number']
                );
            }
            $employeeId = (int) $employee['id'];
            $employeeNumber = (string) $employee['employee_number'];
            $email = trim((string) $employee['email']);
        } else {
            $email = trim((string) ($input['email'] ?? ''));
        }
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'email';
        if (strlen($password) < 12 || strlen($password) > 72) $errors[] = 'password';
        if (!in_array($role, ['admin', 'hr', 'manager', 'employee', 'accountant'], true)) $errors[] = 'role';
        if ($errors !== []) {
            return ApiResponse::json('error', 'Invalid user data.', [], $errors);
        }

        try {
            $id = $this->users->create(
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $employeeId === null ? null : (int) $employeeId
            );
        } catch (PDOException $exception) {
            return ApiResponse::json('error', 'Email already exists.', [], ['email']);
        } catch (\RuntimeException $exception) {
            return ApiResponse::json('error', $exception->getMessage(), [], ['employee_id']);
        }

        $this->audit->record($actor['id'], 'create', 'user', $id, [
            'email' => $email,
            'role' => $role,
            'employee_id' => $employeeId,
            'employee_number' => $employeeNumber,
        ]);
        return ApiResponse::json('success', 'User created.', [
            'id' => $id,
            'email' => $email,
            'role' => $role,
            'employee_id' => $employeeId,
            'employee_number' => $employeeNumber,
        ]);
    }

    public function linkEmployee(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
        $employeeNumber = trim((string) ($input['employee_number'] ?? ''));
        if ($userId === false || $userId < 1 || $employeeNumber === '') {
            return ApiResponse::json(
                'error',
                'Choose an employee login and employee number.',
                [],
                ['user_id', 'employee_number']
            );
        }

        try {
            $employee = $this->users->linkEmployeeAccount((int) $userId, $employeeNumber);
        } catch (PDOException $exception) {
            error_log('Employee account link failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The employee login could not be linked.');
        } catch (\RuntimeException $exception) {
            return ApiResponse::json('error', $exception->getMessage(), [], ['employee_number']);
        }

        $this->audit->record($actor['id'], 'link', 'user', (int) $userId, [
            'employee_id' => (int) $employee['id'],
            'employee_number' => $employee['employee_number'],
        ]);
        return ApiResponse::json('success', 'Employee login linked.', [
            'user_id' => (int) $userId,
            'employee_id' => (int) $employee['id'],
            'employee_number' => $employee['employee_number'],
        ]);
    }

    public function setStatus(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }

        $id = (int) ($input['user_id'] ?? 0);
        $status = (string) ($input['status'] ?? '');
        if ($id < 1 || !in_array($status, ['active', 'inactive'], true)) {
            return ApiResponse::json('error', 'Valid user_id and status are required.', [], ['user_id', 'status']);
        }
        if ($id === $actor['id'] && $status === 'inactive') {
            return ApiResponse::json('not-permitted', 'You cannot deactivate your own account.');
        }

        $target = $this->users->findById($id);
        if ($target === null) {
            return ApiResponse::json('not-found', 'User not found.');
        }
        if ($status === 'inactive') {
            if (!$this->users->deactivateAccount($id, $actor['id'])) {
                if (
                    $target['role'] === 'admin'
                    && $target['status'] === 'active'
                    && $this->users->activeAdministratorCount() <= 1
                ) {
                    return ApiResponse::json('not-permitted', 'At least one active administrator must remain.');
                }
                return ApiResponse::json('error', 'That account is already inactive.');
            }
        } elseif (!$this->users->setStatus($id, $status)) {
            return ApiResponse::json('not-found', 'User not found.');
        }

        $this->audit->record($actor['id'], 'set-status', 'user', $id, ['status' => $status]);
        return ApiResponse::json('success', 'User status updated.', ['user_id' => $id, 'status' => $status]);
    }
}
