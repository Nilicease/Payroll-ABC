<?php

declare(strict_types=1);

namespace Payroll\Http;

/**
 * Parses HTTP input without letting controllers read PHP globals directly.
 */
final class Request
{
    public static function jsonBody(): array
    {
        $body = json_decode(file_get_contents('php://input'), true);
        return is_array($body) ? $body : [];
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }
}
