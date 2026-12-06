<?php

declare(strict_types=1);

namespace Payroll\Services;

use Payroll\Http\SessionManager;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\UserRepository;

/**
 * Authenticates active users and coordinates session/audit side effects.
 */
final class AuthService
{
    public function __construct(
        private UserRepository $users,
        private SessionManager $session,
        private AuditRepository $audit
    ) {
    }

    public function login(string $email, string $password): ?array
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || $user['status'] !== 'active' || !password_verify($password, $user['password'])) {
            return null;
        }

        $this->session->login($user);
        $this->audit->record((int) $user['id'], 'login', 'user', (int) $user['id']);
        return [
            'id' => (int) $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }

    public function logout(): void
    {
        $user = $this->session->currentUser();
        if ($user !== null) {
            $this->audit->record($user['id'], 'logout', 'user', $user['id']);
        }
        $this->session->logout();
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): bool
    {
        $user = $this->users->findById($userId);
        if (
            $user === null
            || $user['status'] !== 'active'
            || !password_verify($currentPassword, $user['password'])
        ) {
            return false;
        }

        if (!$this->users->updatePasswordHash($userId, password_hash($newPassword, PASSWORD_DEFAULT))) {
            return false;
        }

        $this->session->refreshSessionId();
        $this->audit->record($userId, 'change-password', 'user', $userId);
        return true;
    }
}
