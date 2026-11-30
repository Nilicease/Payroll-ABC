<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use Payroll\Http\ApiResponse;
use Payroll\Http\SessionManager;
use Payroll\Services\AuthService;

/**
 * HTTP adapter for login, logout, and identity endpoints.
 */
final class AuthController
{
    public function __construct(
        private AuthService $service,
        private SessionManager $session
    ) {
    }

    public function login(array $input): string
    {
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        if ($email === '' || $password === '') {
            return ApiResponse::json('error', 'Email and password are required.', [], ['email', 'password']);
        }

        $user = $this->service->login($email, $password);
        return $user === null
            ? ApiResponse::json('not-authenticated', 'Invalid email or password.')
            : ApiResponse::json('success', 'Login successful.', $user);
    }

    public function logout(): string
    {
        $this->service->logout();
        return ApiResponse::json('success', 'Logout successful.');
    }

    public function whoAmI(): string
    {
        $user = $this->session->currentUser();
        return $user === null
            ? ApiResponse::json('not-authenticated', 'Not logged in.')
            : ApiResponse::json('success', 'Authenticated user.', $user);
    }
}
