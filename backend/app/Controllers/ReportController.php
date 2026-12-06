<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\ReportRepository;

/**
 * Applies report-level role checks and returns read-only summaries.
 */
final class ReportController
{
    public function __construct(
        private ReportRepository $reports,
        private AccessControl $access
    ) {
    }

    public function remittance(int $periodId): string
    {
        if ($this->access->userFor(['admin', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Payroll report access required.');
        }
        if ($periodId < 1) return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        return ApiResponse::json('success', 'Government remittance summary retrieved.', [
            'remittance' => $this->reports->remittance($periodId),
        ]);
    }

    public function attendance(?string $start, ?string $end): string
    {
        if ($this->access->userFor(['admin', 'hr', 'manager', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'hr', 'manager', 'accountant'], 'Payroll report access required.');
        }
        return ApiResponse::json('success', 'Attendance report retrieved.', [
            'summary' => $this->reports->attendance($start, $end),
            'details' => $this->reports->attendanceDetails($start, $end),
        ]);
    }

    public function departmentCost(int $periodId): string
    {
        if ($this->access->userFor(['admin', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Payroll report access required.');
        }
        if ($periodId < 1) return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        return ApiResponse::json('success', 'Department cost report retrieved.', [
            'departments' => $this->reports->departmentCost($periodId),
        ]);
    }
}
