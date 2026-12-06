<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\PayrollPeriodRepository;
use Payroll\Repositories\UserRepository;

/**
 * Manages payroll-period creation and controlled approval/release transitions.
 */
final class PayrollPeriodController
{
    public function __construct(
        private PayrollPeriodRepository $periods,
        private AccessControl $access,
        private AuditRepository $audit,
        private UserRepository $users
    ) {
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'accountant']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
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
        $user = $this->access->userFor(['admin', 'hr', 'manager', 'accountant', 'employee']);
        if ($user === null) {
            return $this->access->errorFor(
                ['admin', 'hr', 'manager', 'accountant', 'employee'],
                'Payroll staff access required.'
            );
        }
        if ($user['role'] === 'employee') {
            $employeeId = $this->users->employeeId($user['id']);
            if ($employeeId === null) {
                return ApiResponse::json('not-permitted', 'No employee record is linked to this account.');
            }
            return ApiResponse::json('success', 'Payroll periods retrieved.', [
                'periods' => $this->periods->listForEmployee($employeeId),
            ]);
        }
        return ApiResponse::json('success', 'Payroll periods retrieved.', [
            'periods' => $this->periods->list(),
        ]);
    }

    public function delete(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'accountant']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
        }
        $periodId = filter_var($input['period_id'] ?? null, FILTER_VALIDATE_INT);
        if ($periodId === false || $periodId < 1) {
            return ApiResponse::json('error', 'Choose a payroll period to delete.');
        }

        try {
            $period = $this->periods->delete($periodId, true);
        } catch (\Throwable $exception) {
            error_log('Payroll period deletion failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The payroll period could not be deleted.');
        }
        if ($period === null) {
            return ApiResponse::json('not-found', 'Payroll period not found.');
        }
        if ($period['deletion_blocked']) {
            return ApiResponse::json(
                'error',
                'This payroll period cannot be deleted in its current state.'
            );
        }

        $this->audit->record($actor['id'], 'delete', 'payroll_period', $periodId, [
            'name' => $period['name'],
            'status' => $period['status'],
            'payroll_records_removed' => $period['record_count'],
        ]);
        return ApiResponse::json('success', 'Payroll period deleted.', [
            'period_id' => $periodId,
            'payroll_records_removed' => $period['record_count'],
        ]);
    }

    public function approve(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'accountant']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
        }
        $periodId = (int) ($input['period_id'] ?? 0);
        if ($periodId < 1) {
            return ApiResponse::json('error', 'Choose a payroll period to approve.');
        }
        if (!$this->periods->transition($periodId, 'Pending', 'Approved')) {
            return ApiResponse::json('error', 'Only processed, pending payroll periods can be approved.');
        }
        $this->periods->updateRecordStatuses($periodId, 'Approved');
        $this->audit->record($actor['id'], 'approve', 'payroll_period', $periodId);
        return ApiResponse::json('success', 'Payroll approved.', ['period_id' => $periodId, 'status' => 'Approved']);
    }

    public function release(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'accountant']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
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
