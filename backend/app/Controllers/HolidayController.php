<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\HolidayRepository;

/**
 * Role-protected holiday calendar API.
 */
final class HolidayController
{
    private const DEFAULT_MULTIPLIERS_BASIS_POINTS = [
        'regular' => 20000,
        'special_non_working' => 13000,
        'special_working' => 10000,
        'double_regular' => 30000,
        'double_special_non_working' => 15000,
    ];
    private const CREATE_ROLES = ['admin', 'accountant'];
    private const MANAGE_ROLES = ['admin', 'hr', 'accountant'];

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
        $actor = $this->access->userFor(self::CREATE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::CREATE_ROLES, 'Administrator or accountant access required.');
        }
        $validated = $this->validateHoliday($input);
        if ($validated['errors'] !== []) {
            return ApiResponse::json('error', 'Invalid holiday data.', [], $validated['errors']);
        }
        $holiday = $validated['holiday'];

        try {
            $id = $this->holidays->create(
                $holiday['name'],
                $holiday['holiday_date'],
                $holiday['holiday_type'],
                $holiday['multiplier_basis_points']
            );
        } catch (PDOException $exception) {
            if (str_contains($exception->getMessage(), 'UNIQUE constraint failed: holidays.holiday_date')) {
                return ApiResponse::json(
                    'error',
                    'A holiday is already configured for that date.',
                    [],
                    ['holiday_date']
                );
            }
            error_log('Holiday could not be saved: ' . $exception->getMessage());
            return ApiResponse::json('error', 'Holiday could not be saved. Please try again.');
        }

        $this->audit->record($actor['id'], 'create', 'holiday', $id, [
            'name' => $holiday['name'],
            'date' => $holiday['holiday_date'],
            'type' => $holiday['holiday_type'],
            'multiplier_percent' => $holiday['multiplier_basis_points'] / 100,
        ]);
        return ApiResponse::json('success', 'Holiday created.', [
            'id' => $id,
            'holiday_date' => $holiday['holiday_date'],
            'holiday_type' => $holiday['holiday_type'],
            'multiplier_basis_points' => $holiday['multiplier_basis_points'],
        ]);
    }

    public function update(array $input): string
    {
        $actor = $this->access->userFor(self::MANAGE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(
                self::MANAGE_ROLES,
                'Administrator, HR, or accountant access required.'
            );
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose a holiday to update.');
        }
        $validated = $this->validateHoliday($input, true);
        if ($validated['errors'] !== []) {
            return ApiResponse::json('error', 'Invalid holiday data.', [], $validated['errors']);
        }
        $holiday = $validated['holiday'];

        try {
            if (!$this->holidays->update(
                $id,
                $holiday['name'],
                $holiday['holiday_date'],
                $holiday['holiday_type'],
                $holiday['multiplier_basis_points'],
                $holiday['active']
            )) {
                return ApiResponse::json('not-found', 'Holiday not found.');
            }
        } catch (PDOException $exception) {
            if (str_contains($exception->getMessage(), 'UNIQUE constraint failed: holidays.holiday_date')) {
                return ApiResponse::json('error', 'A holiday is already configured for that date.');
            }
            error_log('Holiday update failed: ' . $exception->getMessage());
            return ApiResponse::json('error', 'Holiday could not be updated. Please try again.');
        }

        $this->audit->record($actor['id'], 'update', 'holiday', $id, [
            'name' => $holiday['name'],
            'date' => $holiday['holiday_date'],
            'type' => $holiday['holiday_type'],
            'multiplier_percent' => $holiday['multiplier_basis_points'] / 100,
            'active' => $holiday['active'],
        ]);
        return ApiResponse::json('success', 'Holiday updated.', [
            'id' => $id,
            'holiday_date' => $holiday['holiday_date'],
            'holiday_type' => $holiday['holiday_type'],
            'multiplier_basis_points' => $holiday['multiplier_basis_points'],
            'active' => $holiday['active'] ? 1 : 0,
        ]);
    }

    public function delete(array $input): string
    {
        $actor = $this->access->userFor(self::MANAGE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(
                self::MANAGE_ROLES,
                'Administrator, HR, or accountant access required.'
            );
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose a holiday to delete.');
        }
        $holiday = $this->holidays->find($id);
        if ($holiday === null) {
            return ApiResponse::json('not-found', 'Holiday not found.');
        }
        try {
            if (!$this->holidays->delete($id)) {
                return ApiResponse::json('not-found', 'Holiday not found.');
            }
        } catch (PDOException $exception) {
            error_log('Holiday deletion failed: ' . $exception->getMessage());
            return ApiResponse::json('error', 'Holiday could not be deleted. Please try again.');
        }
        $this->audit->record($actor['id'], 'delete', 'holiday', $id, [
            'name' => $holiday['name'],
            'date' => $holiday['holiday_date'],
            'type' => $holiday['holiday_type'],
        ]);
        return ApiResponse::json('success', 'Holiday deleted.', ['id' => $id]);
    }

    public function updateMultiplier(array $input): string
    {
        $actor = $this->access->userFor(self::MANAGE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(
                self::MANAGE_ROLES,
                'Administrator, HR, or accountant access required.'
            );
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $multiplier = $input['multiplier_basis_points'] ?? null;
        if (
            $id === false || $id < 1
            || filter_var($multiplier, FILTER_VALIDATE_INT) === false
            || (int) $multiplier < 0
            || (int) $multiplier > 100000
        ) {
            return ApiResponse::json('error', 'Enter a holiday multiplier between 0% and 1,000%.');
        }
        if (!$this->holidays->updateMultiplier($id, (int) $multiplier)) {
            return ApiResponse::json('not-found', 'Holiday not found or multiplier is unchanged.');
        }
        $this->audit->record($actor['id'], 'update', 'holiday', $id, [
            'multiplier_percent' => (int) $multiplier / 100,
        ]);
        return ApiResponse::json('success', 'Holiday multiplier updated.', [
            'id' => $id,
            'multiplier_basis_points' => (int) $multiplier,
        ]);
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function validateHoliday(array $input, bool $updating = false): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $date = trim((string) ($input['holiday_date'] ?? ''));
        $type = (string) ($input['holiday_type'] ?? '');
        $multiplier = $input['multiplier_basis_points']
            ?? self::DEFAULT_MULTIPLIERS_BASIS_POINTS[$type]
            ?? null;
        $active = $this->booleanValue($input['active'] ?? ($updating ? null : true));
        $errors = [];
        if ($name === '') $errors[] = 'name';
        if (!$this->validDate($date)) $errors[] = 'holiday_date';
        if (!isset(self::DEFAULT_MULTIPLIERS_BASIS_POINTS[$type])) $errors[] = 'holiday_type';
        if (
            filter_var($multiplier, FILTER_VALIDATE_INT) === false
            || (int) $multiplier < 0
            || (int) $multiplier > 100000
        ) {
            $errors[] = 'multiplier_basis_points';
        }
        if ($active === null) $errors[] = 'active';

        return [
            'errors' => $errors,
            'holiday' => [
                'name' => $name,
                'holiday_date' => $date,
                'holiday_type' => $type,
                'multiplier_basis_points' => filter_var($multiplier, FILTER_VALIDATE_INT) === false
                    ? 0
                    : (int) $multiplier,
                'active' => $active ?? true,
            ],
        ];
    }

    private function booleanValue(mixed $value): ?bool
    {
        if (in_array($value, [true, 1, '1'], true)) return true;
        if (in_array($value, [false, 0, '0'], true)) return false;
        return null;
    }
}
