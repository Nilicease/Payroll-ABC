<?php

declare(strict_types=1);

namespace Payroll\Http;

/**
 * Provides a consistent authentication and role check for API controllers.
 */
final class AccessControl
{
    public function __construct(private SessionManager $session)
    {
    }

    public function userFor(array $roles): ?array
    {
        $user = $this->session->currentUser();
        return $user !== null && in_array($user['role'], $roles, true) ? $user : null;
    }

    public function errorFor(array $roles, string $message = 'Access denied.'): string
    {
        return $this->session->currentUser() === null
            ? ApiResponse::json('not-authenticated', 'Not logged in.')
            : ApiResponse::json('not-permitted', $message);
    }
}
