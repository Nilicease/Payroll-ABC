<?php

declare(strict_types=1);

namespace Payroll\Http;

/**
 * Keeps API response formatting and HTTP status mapping out of controllers.
 */
final class ApiResponse
{
    public static function json(
        string $status,
        string $message,
        array $data = [],
        array $errors = [],
        array $meta = []
    ): string {
        http_response_code(match ($status) {
            'not-authenticated' => 401,
            'not-permitted' => 403,
            'not-found' => 404,
            'internal-error' => 500,
            'error' => 422,
            default => 200,
        });

        return json_encode([
            'status' => $status,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
            'meta' => array_merge(['time' => date(DATE_ATOM)], $meta),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
