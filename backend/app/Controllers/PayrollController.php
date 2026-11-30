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
        $user = $this->access->userFor(['admin', 'hr']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        }

        try {
            $count = $this->service->process($periodId, $user['id']);
            return ApiResponse::json('success', 'Payroll processed.', [
                'period_id' => $periodId,
                'employee_count' => $count,
            ]);
        } catch (RuntimeException $exception) {
            $status = match ($exception->getCode()) {
                404 => 'not-found',
                409 => 'error',
                default => 'internal-error',
            };
            if ($status === 'internal-error') {
                error_log('Payroll processing failed: ' . $exception->getMessage());
                return ApiResponse::json('internal-error', 'Payroll processing failed.');
            }
            return ApiResponse::json($status, $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('Payroll processing failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Payroll processing failed.');
        }
    }

    public function register(int $periodId): string
    {
        if ($this->access->userFor(['admin', 'hr', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'hr', 'accountant'], 'Payroll report access required.');
        }
        if ($periodId < 1) {
            return ApiResponse::json('error', 'period_id is required.', [], ['period_id']);
        }

        return ApiResponse::json('success', 'Payroll register retrieved.', [
            'records' => $this->service->register($periodId),
        ]);
    }
}
