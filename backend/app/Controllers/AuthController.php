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

    public function changePassword(array $input): string
    {
        $user = $this->session->currentUser();
        if ($user === null) {
            return ApiResponse::json('not-authenticated', 'Not logged in.');
        }

        $currentPassword = (string) ($input['current_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        $confirmation = (string) ($input['new_password_confirmation'] ?? '');
        if ($currentPassword === '') {
            return ApiResponse::json('error', 'Enter your current password.', [], ['current_password']);
        }
        if (strlen($newPassword) < 12 || strlen($newPassword) > 72) {
            return ApiResponse::json('error', 'Choose a new password between 12 and 72 characters.', [], ['new_password']);
        }
        if (!hash_equals($newPassword, $confirmation)) {
            return ApiResponse::json('error', 'The new passwords do not match.', [], ['new_password_confirmation']);
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return ApiResponse::json('error', 'Choose a password you have not used for this account.', [], ['new_password']);
        }
        if (!$this->service->changePassword($user['id'], $currentPassword, $newPassword)) {
            return ApiResponse::json('error', 'Your current password is incorrect. Please try again.');
        }

        return ApiResponse::json('success', 'Password changed successfully.');
    }

    public function whoAmI(): string
    {
        $user = $this->session->currentUser();
        return $user === null
            ? ApiResponse::json('not-authenticated', 'Not logged in.')
            : ApiResponse::json('success', 'Authenticated user.', $user);
    }
}
