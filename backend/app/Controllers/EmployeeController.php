<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\EmployeeRepository;

/**
 * Validates employee requests and delegates persistence to the repository.
 */
final class EmployeeController
{
    public function __construct(
        private EmployeeRepository $employees,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function list(string $search): string
    {
        if ($this->access->userFor(['admin', 'hr', 'manager', 'accountant']) === null) {
            return $this->access->errorFor(['admin', 'hr', 'manager', 'accountant'], 'Payroll staff access required.');
        }
        return ApiResponse::json('success', 'Employees retrieved.', [
            'employees' => $this->employees->list(trim($search)),
        ]);
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }

        $required = ['employee_number', 'first_name', 'last_name', 'hire_date'];
        $errors = [];
        foreach ($required as $field) {
            if (trim((string) ($input[$field] ?? '')) === '') $errors[] = $field;
        }
        $payType = (string) ($input['pay_type'] ?? 'monthly');
        if (!in_array($payType, ['hourly', 'daily', 'monthly'], true)) $errors[] = 'pay_type';
        foreach (['base_rate', 'allowance'] as $field) {
            $value = $input[$field] ?? 0;
            if (!is_numeric($value) || (float) $value < 0) $errors[] = $field;
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Incomplete or invalid employee data.', [], $errors);
        }

        $data = [
            'employee_number' => trim($input['employee_number']),
            'first_name' => trim($input['first_name']),
            'middle_name' => trim((string) ($input['middle_name'] ?? '')) ?: null,
            'last_name' => trim($input['last_name']),
            'email' => trim((string) ($input['email'] ?? '')) ?: null,
            'phone' => trim((string) ($input['phone'] ?? '')) ?: null,
            'sex' => (string) ($input['sex'] ?? 'unspecified'),
            'birthday' => trim((string) ($input['birthday'] ?? '')) ?: null,
            'civil_status' => (string) ($input['civil_status'] ?? 'single'),
            'department_id' => $input['department_id'] ?? null,
            'position_id' => $input['position_id'] ?? null,
            'hire_date' => $input['hire_date'],
            'pay_type' => $payType,
            'base_rate_php' => (float) ($input['base_rate'] ?? 0),
            'allowance_php' => (float) ($input['allowance'] ?? 0),
        ];

        try {
            $id = $this->employees->create($data);
        } catch (PDOException $exception) {
            return ApiResponse::json(
                'error',
                'Employee could not be saved. Check duplicate IDs or invalid references.',
                [],
                ['employee']
            );
        }

        $this->audit->record($actor['id'], 'create', 'employee', $id, [
            'employee_number' => $data['employee_number'],
        ]);
        return ApiResponse::json('success', 'Employee created.', ['id' => $id]);
    }

    public function setStatus(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }
        $id = (int) ($input['employee_id'] ?? 0);
        $status = (string) ($input['employment_status'] ?? '');
        if ($id < 1 || !in_array($status, ['active', 'inactive', 'terminated'], true)) {
            return ApiResponse::json(
                'error',
                'Valid employee_id and employment_status are required.',
                [],
                ['employee_id', 'employment_status']
            );
        }
        if (!$this->employees->setStatus($id, $status)) {
            return ApiResponse::json('not-found', 'Employee not found.');
        }
        $this->audit->record($actor['id'], 'set-status', 'employee', $id, ['employment_status' => $status]);
        return ApiResponse::json('success', 'Employee status updated.', [
            'employee_id' => $id,
            'employment_status' => $status,
        ]);
    }
}
