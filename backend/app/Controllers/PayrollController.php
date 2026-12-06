<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use Payroll\Http\ApiResponse;
use Payroll\Http\AccessControl;
use Payroll\Services\PayrollService;
use RuntimeException;
use Throwable;

/**
 * Checks payroll request permissions and delegates business work to the service.
 */
final class PayrollController
{
    public function __construct(
        private PayrollService $service,
        private AccessControl $access
    ) {
    }

    public function process(int $periodId): string
    {
        return $this->processPeriod($periodId, false);
    }

    public function reprocess(int $periodId): string
    {
        return $this->processPeriod($periodId, true);
    }

    private function processPeriod(int $periodId, bool $reprocess): string
    {
        $user = $this->access->userFor(['admin', 'accountant']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Administrator or accountant access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        }

        try {
            $count = $reprocess
                ? $this->service->reprocess($periodId, $user['id'])
                : $this->service->process($periodId, $user['id']);
            return ApiResponse::json('success', $reprocess ? 'Payroll reprocessed.' : 'Payroll processed.', [
                'period_id' => $periodId,
                'employee_count' => $count,
                'status' => 'Processed',
            ]);
        } catch (RuntimeException $exception) {
            $status = match ($exception->getCode()) {
                404 => 'not-found',
                409 => 'error',
                default => 'internal-error',
            };
            if ($status === 'internal-error') {
                error_log('Payroll calculation failed: ' . $exception->getMessage());
                return ApiResponse::json('internal-error', 'Payroll could not be calculated.');
            }
            return ApiResponse::json($status, $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('Payroll calculation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Payroll could not be calculated.');
        }
    }

    public function register(int $periodId): string
    {
        if ($this->access->userFor(['admin', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'accountant'], 'Payroll report access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        }

        return ApiResponse::json('success', 'Payroll register retrieved.', [
            'records' => $this->service->register($periodId),
        ]);
    }
}
