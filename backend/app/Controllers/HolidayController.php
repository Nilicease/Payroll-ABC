<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\HolidayRepository;

/**
 * Admin-maintained holiday calendar API.
 */
final class HolidayController
{
    private const DEFAULT_MULTIPLIERS = [
        'regular' => 2.00,
        'special_non_working' => 1.30,
        'special_working' => 1.00,
        'double_regular' => 3.00,
        'double_special_non_working' => 1.50,
    ];

    public function __construct(
        private HolidayRepository $holidays,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function list(): string
    {
        if ($this->access->userFor(['admin', 'hr', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'hr', 'accountant'], 'Payroll calendar access required.');
        }
        return ApiResponse::json('success', 'Holiday calendar retrieved.', [
            'holidays' => $this->holidays->list(),
        ]);
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin']);
        if ($actor === null) {
            return $this->access->errorFor(['admin'], 'Administrator access required.');
        }
        $name = trim((string) ($input['name'] ?? ''));
        $date = trim((string) ($input['holiday_date'] ?? ''));
        $type = (string) ($input['holiday_type'] ?? '');
        $errors = [];
        if ($name === '') $errors[] = 'name';
        if (!$this->validDate($date)) $errors[] = 'holiday_date';
        if (!isset(self::DEFAULT_MULTIPLIERS[$type])) $errors[] = 'holiday_type';
        $multiplier = $input['multiplier'] ?? self::DEFAULT_MULTIPLIERS[$type] ?? null;
        if (!is_numeric($multiplier) || (float) $multiplier < 0) $errors[] = 'multiplier';
        if ($errors !== []) {
            return ApiResponse::json('error', 'Invalid holiday data.', [], $errors);
        }

        try {
            $id = $this->holidays->create($name, $date, $type, (float) $multiplier);
        } catch (PDOException $exception) {
            return ApiResponse::json('error', 'A holiday is already configured for that date.', [], ['holiday_date']);
        }

        $this->audit->record($actor['id'], 'create', 'holiday', $id, [
            'name' => $name,
            'date' => $date,
            'type' => $type,
            'multiplier' => (float) $multiplier,
        ]);
        return ApiResponse::json('success', 'Holiday created.', [
            'id' => $id,
            'holiday_date' => $date,
            'holiday_type' => $type,
            'multiplier' => (float) $multiplier,
        ]);
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
