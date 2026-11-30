<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use InvalidArgumentException;
use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Services\AttendanceService;

/**
 * Translates attendance HTTP input into service calls and API responses.
 */
final class AttendanceController
{
    public function __construct(
        private AttendanceService $service,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function record(array $input): string
    {
        $user = $this->access->userFor(['admin', 'hr']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }

        try {
            $data = $this->service->record($input);
            $this->audit->record($user['id'], 'record', 'attendance', $data['id'], [
                'employee_id' => $data['employee_id'],
                'date' => $data['attendance_date'],
                'status' => $data['status'],
            ]);
            return ApiResponse::json('success', 'Attendance recorded.', $data);
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage(), [], ['attendance']);
        } catch (PDOException $exception) {
            error_log('Attendance save failed: ' . $exception->getMessage());
            http_response_code(500);
            return ApiResponse::json('internal-error', 'Attendance could not be saved.', [], ['attendance']);
        }
    }

    public function list(?int $employeeId): string
    {
        if ($this->access->userFor(['admin', 'hr', 'manager', 'accountant']) === null) {
            return $this->access->errorFor(
                ['admin', 'hr', 'manager', 'accountant'],
                'Payroll staff access required.'
            );
        }

        return ApiResponse::json(
            'success',
            'Attendance retrieved.',
            ['attendance' => $this->service->list($employeeId)]
        );
    }
}
