<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\PayrollPeriodRepository;
use Payroll\Repositories\UserRepository;

/**
 * Builds a response from saved payroll data; never recalculates a payslip.
 */
final class PayslipController
{
    public function __construct(
        private PayrollPeriodRepository $periods,
        private UserRepository $users,
        private AccessControl $access
    ) {
    }

    public function show(?int $employeeId, int $periodId): string
    {
        $user = $this->access->userFor(['admin', 'accountant', 'employee']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'accountant', 'employee'], 'Payslip access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        }
        if ($user['role'] === 'employee') {
            $linkedEmployeeId = $this->users->employeeId($user['id']);
            if ($linkedEmployeeId === null) {
                return ApiResponse::json('not-permitted', 'No employee record is linked to this account.');
            }
            if ($employeeId !== null && $employeeId !== $linkedEmployeeId) {
                return ApiResponse::json('not-permitted', 'Employees may view only their own payslip.');
            }
            $employeeId = $linkedEmployeeId;
        } elseif ($employeeId === null || $employeeId < 1) {
            return ApiResponse::json('error', 'employee_id is required.', [], ['employee_id']);
        }

        $payslip = $this->periods->payslip($employeeId, $periodId);
        return $payslip === null
            ? ApiResponse::json('not-found', 'No payslip available.')
            : ApiResponse::json('success', 'Payslip retrieved.', ['payslip' => $payslip]);
    }

    public function batch(int $periodId): string
    {
        if ($this->access->userFor(['admin', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'Choose a payroll period.');
        }
        $payslips = $this->periods->payslipsForPeriod($periodId);
        return $payslips === []
            ? ApiResponse::json('not-found', 'No payslips are available for this period.')
            : ApiResponse::json('success', 'Payslips retrieved.', ['payslips' => $payslips]);
    }
}
