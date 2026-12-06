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
            ini_set('session.use_strict_mode', '1');
            $params = session_get_cookie_params();
            session_set_cookie_params([
                'lifetime' => $params['lifetime'],
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'] || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }

    public function refreshSessionId(): void
    {
        $this->start();
        session_regenerate_id(true);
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
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Strict',
            ]);
        }
        session_destroy();
    }
}
