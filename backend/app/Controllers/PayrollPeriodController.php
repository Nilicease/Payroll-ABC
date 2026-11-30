<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\PayrollPeriodRepository;

/**
 * Manages payroll-period creation and controlled approval/release transitions.
 */
final class PayrollPeriodController
{
    public function __construct(
        private PayrollPeriodRepository $periods,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        $type = (string) ($input['period_type'] ?? '');
        $start = trim((string) ($input['start_date'] ?? ''));
        $end = trim((string) ($input['end_date'] ?? ''));
        $errors = [];
        if ($name === '') $errors[] = 'name';
        if (!in_array($type, ['weekly', 'semimonthly', 'monthly'], true)) $errors[] = 'period_type';
        if (!$this->validDate($start) || !$this->validDate($end) || $end < $start) $errors[] = 'date_range';
        if ($errors !== []) {
            return ApiResponse::json('error', 'Invalid payroll period.', [], $errors);
        }

        try {
            $id = $this->periods->create($name, $type, $start, $end);
        } catch (PDOException $exception) {
            return ApiResponse::json('error', 'The payroll period could not be created.', [], ['payroll_period']);
        }
        $this->audit->record($actor['id'], 'create', 'payroll_period', $id, [
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
        ]);
        return ApiResponse::json('success', 'Payroll period created.', ['id' => $id, 'status' => 'Pending']);
    }

    public function list(): string
    {
        if ($this->access->userFor(['admin', 'hr', 'manager', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'hr', 'manager', 'accountant'], 'Payroll staff access required.');
        }
        return ApiResponse::json('success', 'Payroll periods retrieved.', ['periods' => $this->periods->list()]);
    }

    public function approve(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }
        $periodId = (int) ($input['period_id'] ?? 0);
        if ($periodId < 1 || !$this->periods->transition($periodId, 'Pending', 'Approved')) {
            return ApiResponse::json('not-found', 'Pending payroll period not found.');
        }
        $this->periods->updateRecordStatuses($periodId, 'Approved');
        $this->audit->record($actor['id'], 'approve', 'payroll_period', $periodId);
        return ApiResponse::json('success', 'Payroll approved.', ['period_id' => $periodId, 'status' => 'Approved']);
    }

    public function release(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }
        $periodId = (int) ($input['period_id'] ?? 0);
        if ($periodId < 1) {
            return ApiResponse::json('not-found', 'Payroll period not found.');
        }
        if (!$this->periods->transition($periodId, 'Approved', 'Released')) {
            return ApiResponse::json('error', 'Only approved payroll periods can be released.');
        }
        $this->periods->updateRecordStatuses($periodId, 'Released');
        $this->audit->record($actor['id'], 'release', 'payroll_period', $periodId);
        return ApiResponse::json('success', 'Payroll released.', ['period_id' => $periodId, 'status' => 'Released']);
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
