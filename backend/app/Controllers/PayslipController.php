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

    public function show(int $employeeId, int $periodId): string
    {
        $user = $this->access->userFor(['admin', 'hr', 'employee']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'hr', 'employee'], 'Payslip access required.');
        }
        if ($employeeId < 1 || $periodId < 1) {
            return ApiResponse::json('error', 'employee_id and period_id are required.', [], ['employee_id', 'period_id']);
        }
        if ($user['role'] === 'employee' && $this->users->employeeId($user['id']) !== $employeeId) {
            return ApiResponse::json('not-permitted', 'Employees may view only their own payslip.');
        }

        $payslip = $this->periods->payslip($employeeId, $periodId);
        return $payslip === null
            ? ApiResponse::json('not-found', 'No payslip available.')
            : ApiResponse::json('success', 'Payslip retrieved.', ['payslip' => $payslip]);
    }
}
