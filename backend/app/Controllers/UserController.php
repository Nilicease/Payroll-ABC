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

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }

        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $role = (string) ($input['role'] ?? 'employee');
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'email';
        if (strlen($password) < 8) $errors[] = 'password';
        if (!in_array($role, ['admin', 'hr', 'manager', 'employee', 'accountant'], true)) $errors[] = 'role';
        if ($errors !== []) {
            return ApiResponse::json('error', 'Invalid user data.', [], $errors);
        }

        try {
            $id = $this->users->create($email, password_hash($password, PASSWORD_DEFAULT), $role);
        } catch (PDOException $exception) {
            return ApiResponse::json('error', 'Email already exists.', [], ['email']);
        }

        $this->audit->record($actor['id'], 'create', 'user', $id, ['email' => $email, 'role' => $role]);
        return ApiResponse::json('success', 'User created.', ['id' => $id, 'email' => $email, 'role' => $role]);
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
        if (!$this->users->setStatus($id, $status)) {
            return ApiResponse::json('not-found', 'User not found.');
        }

        $this->audit->record($actor['id'], 'set-status', 'user', $id, ['status' => $status]);
        return ApiResponse::json('success', 'User status updated.', ['user_id' => $id, 'status' => $status]);
    }
}
