<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use InvalidArgumentException;
use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\PayrollRulesRepository;
use Throwable;

/**
 * Role-protected endpoints for payroll calculation settings.
 */
final class PayrollRulesController
{
    private const WRITE_ROLES = ['admin', 'accountant'];
    private const RATE_LIMITS = [
        'overtime_multiplier_basis_points' => [0, 50000],
        'night_shift_differential_basis_points' => [0, 10000],
        'monthly_hours_divisor' => [1, 744],
        'regular_hours_per_day' => [1, 24],
    ];

    public function __construct(
        private PayrollRulesRepository $rules,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function show(): string
    {
        if ($this->access->userFor(self::WRITE_ROLES) === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        return ApiResponse::json('success', 'Payroll rules retrieved.', [
            'settings' => $this->rules->settings(),
            'tax_brackets' => $this->rules->taxBrackets(),
        ]);
    }

    public function update(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }

        try {
            $settings = $this->validateSettings($input['settings'] ?? null);
            $taxBrackets = $this->validateTaxBrackets($input['tax_brackets'] ?? null);
            $this->rules->save($settings, $taxBrackets);
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('Payroll rules update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Payroll rules could not be saved.');
        }

        $this->audit->record($actor['id'], 'update', 'payroll_rules', null, [
            'settings' => $settings,
            'tax_bracket_count' => count($taxBrackets),
        ]);
        return ApiResponse::json('success', 'Payroll rules saved.');
    }

    public function listDeductions(): string
    {
        if ($this->access->userFor(self::WRITE_ROLES) === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        return ApiResponse::json('success', 'Deduction schedules retrieved.', [
            'deductions' => $this->rules->deductions(),
        ]);
    }

    public function createDeduction(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        try {
            $deduction = $this->validateDeduction($input);
            $id = $this->rules->createDeduction($deduction);
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'A deduction with that code already exists.');
            }
            error_log('Deduction schedule creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The deduction schedule could not be saved.');
        } catch (Throwable $exception) {
            error_log('Deduction schedule creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The deduction schedule could not be saved.');
        }

        $this->audit->record($actor['id'], 'create', 'deduction_schedule', $id, [
            'code' => $deduction['code'],
            'name' => $deduction['name'],
            'rate_percent' => $deduction['rate_basis_points'] / 100,
            'monthly_cap_php' => $deduction['monthly_cap_php'],
            'active' => $deduction['active'],
        ]);
        return ApiResponse::json('success', 'Deduction schedule created.', ['id' => $id]);
    }

    public function updateDeduction(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose a deduction schedule to update.');
        }
        try {
            $deduction = $this->validateDeduction($input);
            if (!$this->rules->updateDeduction($id, $deduction)) {
                return ApiResponse::json('not-found', 'Deduction schedule not found.');
            }
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'A deduction with that code already exists.');
            }
            error_log('Deduction schedule update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The deduction schedule could not be saved.');
        } catch (Throwable $exception) {
            error_log('Deduction schedule update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The deduction schedule could not be saved.');
        }

        $this->audit->record($actor['id'], 'update', 'deduction_schedule', $id, [
            'code' => $deduction['code'],
            'name' => $deduction['name'],
            'rate_percent' => $deduction['rate_basis_points'] / 100,
            'monthly_cap_php' => $deduction['monthly_cap_php'],
            'active' => $deduction['active'],
        ]);
        return ApiResponse::json('success', 'Deduction schedule updated.');
    }

    public function deleteDeduction(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose a deduction schedule to remove.');
        }
        if (!$this->rules->deleteDeduction($id)) {
            return ApiResponse::json('not-found', 'Deduction schedule not found.');
        }
        $this->audit->record($actor['id'], 'delete', 'deduction_schedule', $id, []);
        return ApiResponse::json('success', 'Deduction schedule removed.');
    }

    private function validateDeduction(array $raw): array
    {
        $code = strtoupper(trim((string) ($raw['code'] ?? '')));
        $name = trim((string) ($raw['name'] ?? ''));
        $rateBasisPoints = $raw['rate_basis_points'] ?? null;
        $monthlyCap = $raw['monthly_cap_php'] ?? null;
        $active = $raw['active'] ?? null;
        if (
            !preg_match('/^[A-Z][A-Z0-9_]{0,29}$/', $code)
            || $code === 'TAX'
            || $name === ''
            || strlen($name) > 100
            || filter_var($rateBasisPoints, FILTER_VALIDATE_INT) === false
            || (int) $rateBasisPoints < 0
            || (int) $rateBasisPoints > 10000
            || ($monthlyCap !== null && $monthlyCap !== ''
                && (!is_numeric($monthlyCap) || (float) $monthlyCap < 0 || (float) $monthlyCap > 1000000000))
            || !in_array($active, [0, 1, '0', '1', false, true], true)
        ) {
            throw new InvalidArgumentException('Enter a name, valid code, percentage, and optional monthly cap.');
        }
        return [
            'code' => $code,
            'name' => $name,
            'rate_basis_points' => (int) $rateBasisPoints,
            'monthly_cap_php' => $monthlyCap === null || $monthlyCap === ''
                ? null
                : round((float) $monthlyCap, 2),
            'active' => filter_var($active, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        ];
    }

    private function validateSettings(mixed $raw): array
    {
        if (!is_array($raw) || array_diff(array_keys(self::RATE_LIMITS), array_keys($raw)) !== []) {
            throw new InvalidArgumentException('Complete all payroll rate fields before saving.');
        }
        $settings = [];
        foreach (self::RATE_LIMITS as $key => [$minimum, $maximum]) {
            $value = $raw[$key] ?? null;
            $isBasisPoints = str_ends_with($key, '_basis_points');
            if (
                ($isBasisPoints && filter_var($value, FILTER_VALIDATE_INT) === false)
                || (!$isBasisPoints && !is_numeric($value))
                || (float) $value < $minimum
                || (float) $value > $maximum
            ) {
                throw new InvalidArgumentException('Enter valid values for the payroll rates and work hours.');
            }
            $settings[$key] = $isBasisPoints ? (int) $value : (float) $value;
        }
        return $settings;
    }

    private function validateTaxBrackets(mixed $raw): array
    {
        if (!is_array($raw) || count($raw) < 1 || count($raw) > 10) {
            throw new InvalidArgumentException('Add between 1 and 10 annual tax brackets.');
        }

        $brackets = [];
        $previousUpperBound = 0.0;
        foreach (array_values($raw) as $index => $bracket) {
            if (!is_array($bracket)) {
                throw new InvalidArgumentException('Review the annual tax brackets and try again.');
            }
            $rate = $bracket['marginal_rate_basis_points'] ?? null;
            $upperBound = $bracket['upper_bound_php'] ?? null;
            $isLast = $index === count($raw) - 1;
            if (
                filter_var($rate, FILTER_VALIDATE_INT) === false
                || (int) $rate < 0
                || (int) $rate > 10000
                || (!$isLast && (!is_numeric($upperBound) || (float) $upperBound <= $previousUpperBound))
                || ($isLast && $upperBound !== null && $upperBound !== '' && !is_numeric($upperBound))
            ) {
                throw new InvalidArgumentException('Tax brackets must have increasing annual limits and rates from 0% to 100%.');
            }
            $parsedUpperBound = $upperBound === null || $upperBound === '' ? null : (float) $upperBound;
            if ($isLast && $parsedUpperBound !== null) {
                throw new InvalidArgumentException('The final annual tax bracket must have no upper limit.');
            }
            $brackets[] = [
                'upper_bound_php' => $parsedUpperBound,
                'marginal_rate_basis_points' => (int) $rate,
            ];
            if ($parsedUpperBound !== null) {
                $previousUpperBound = $parsedUpperBound;
            }
        }
        return $brackets;
    }
}
