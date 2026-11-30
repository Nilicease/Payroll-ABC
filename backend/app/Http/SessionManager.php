<?php

declare(strict_types=1);

namespace Payroll\Http;

/**
 * Owns session lifecycle, inactivity timeout, and role authorization.
 */
final class SessionManager
{
    public function __construct(private int $timeoutSeconds = 1800)
    {
    }

    public function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public function currentUser(): ?array
    {
        $this->start();
        if (!isset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role'])) {
            return null;
        }

        if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > $this->timeoutSeconds) {
            $this->logout();
            return null;
        }

        $_SESSION['last_activity'] = time();
        return [
            'id' => (int) $_SESSION['user_id'],
            'email' => (string) $_SESSION['username'],
            'role' => (string) $_SESSION['role'],
        ];
    }

    public function hasRole(array $roles): bool
    {
        $user = $this->currentUser();
        return $user !== null && in_array($user['role'], $roles, true);
    }

    public function login(array $user): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = (string) $user['email'];
        $_SESSION['role'] = (string) $user['role'];
        $_SESSION['last_activity'] = time();
    }

    public function logout(): void
    {
        $this->start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
