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
        $user = $this->access->userFor(['admin', 'hr', 'manager', 'accountant']);
        if ($user === null) {
            return $this->access->errorFor(['admin', 'hr', 'manager', 'accountant'], 'Payroll staff access required.');
        }
        $employees = $this->employees->list(trim($search));
        if (!in_array($user['role'], ['admin', 'hr'], true)) {
            foreach ($employees as &$employee) {
                unset($employee['pay_type'], $employee['base_rate_php'], $employee['allowance_php']);
            }
            unset($employee);
        }
        return ApiResponse::json('success', 'Employees retrieved.', [
            'employees' => $employees,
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
        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'email';
        $sex = (string) ($input['sex'] ?? 'unspecified');
        if (!in_array($sex, ['female', 'male', 'other', 'unspecified'], true)) $errors[] = 'sex';
        $civilStatus = (string) ($input['civil_status'] ?? 'single');
        if (!in_array($civilStatus, ['single', 'married', 'widowed', 'divorced', 'seperated'], true)) {
            $errors[] = 'civil_status';
        }
        $birthday = trim((string) ($input['birthday'] ?? ''));
        if ($birthday !== '' && !$this->validDate($birthday)) $errors[] = 'birthday';
        $hireDate = trim((string) ($input['hire_date'] ?? ''));
        if ($hireDate !== '' && !$this->validDate($hireDate)) $errors[] = 'hire_date';
        if (strlen(trim((string) ($input['phone'] ?? ''))) > 40) $errors[] = 'phone';
        $payType = (string) ($input['pay_type'] ?? 'monthly');
        if (!in_array($payType, ['hourly', 'daily', 'monthly'], true)) $errors[] = 'pay_type';
        foreach (['base_rate', 'allowance'] as $field) {
            $value = $input[$field] ?? 0;
            if (
                !is_numeric($value) || !is_finite((float) $value)
                || (float) $value < 0 || (float) $value > 1000000000
            ) {
                $errors[] = $field;
            }
        }
        $departmentId = $this->optionalId($input['department_id'] ?? null, 'department_id', $errors);
        $positionId = $this->optionalId($input['position_id'] ?? null, 'position_id', $errors);
        if (
            $errors === []
            && !$this->employees->assignmentExists($departmentId, $positionId)
        ) {
            $errors[] = 'department_id';
            $errors[] = 'position_id';
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Incomplete or invalid employee data.', [], $errors);
        }

        $data = [
            'employee_number' => trim($input['employee_number']),
            'first_name' => trim($input['first_name']),
            'middle_name' => trim((string) ($input['middle_name'] ?? '')) ?: null,
            'last_name' => trim($input['last_name']),
            'email' => $email ?: null,
            'phone' => trim((string) ($input['phone'] ?? '')) ?: null,
            'sex' => $sex,
            'birthday' => $birthday ?: null,
            'civil_status' => $civilStatus,
            'department_id' => $departmentId,
            'position_id' => $positionId,
            'hire_date' => $hireDate,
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

    public function update(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }

        $employeeId = filter_var($input['employee_id'] ?? null, FILTER_VALIDATE_INT);
        $errors = [];
        if ($employeeId === false || $employeeId < 1) $errors[] = 'employee_id';
        foreach (['employee_number', 'first_name', 'last_name', 'hire_date'] as $field) {
            if (trim((string) ($input[$field] ?? '')) === '') $errors[] = $field;
        }
        $email = trim((string) ($input['email'] ?? ''));
        if ($actor['role'] === 'hr' && $employeeId !== false && $employeeId > 0) {
            $existingEmployee = $this->employees->find((int) $employeeId);
            if ($existingEmployee === null) {
                return ApiResponse::json('not-found', 'Employee not found.');
            }
            if ($email !== trim((string) ($existingEmployee['email'] ?? ''))) {
                return ApiResponse::json(
                    'not-permitted',
                    'Only administrators can change an employee email address.',
                    [],
                    ['email']
                );
            }
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'email';
        $phone = trim((string) ($input['phone'] ?? ''));
        if (strlen($phone) > 40) $errors[] = 'phone';
        $sex = (string) ($input['sex'] ?? 'unspecified');
        if (!in_array($sex, ['female', 'male', 'other', 'unspecified'], true)) $errors[] = 'sex';
        $civilStatus = (string) ($input['civil_status'] ?? 'single');
        if (!in_array($civilStatus, ['single', 'married', 'widowed', 'divorced', 'seperated'], true)) {
            $errors[] = 'civil_status';
        }
        $birthday = trim((string) ($input['birthday'] ?? ''));
        if ($birthday !== '' && !$this->validDate($birthday)) $errors[] = 'birthday';
        $hireDate = trim((string) ($input['hire_date'] ?? ''));
        if (!$this->validDate($hireDate)) $errors[] = 'hire_date';
        $status = (string) ($input['employment_status'] ?? '');
        if (!in_array($status, ['active', 'inactive', 'terminated'], true)) $errors[] = 'employment_status';
        $payType = (string) ($input['pay_type'] ?? '');
        if (!in_array($payType, ['hourly', 'daily', 'monthly'], true)) $errors[] = 'pay_type';
        $baseRate = $input['base_rate'] ?? null;
        $allowance = $input['allowance'] ?? null;
        foreach (['base_rate' => $baseRate, 'allowance' => $allowance] as $field => $value) {
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 1000000000) {
                $errors[] = $field;
            }
        }
        $departmentId = $this->optionalId($input['department_id'] ?? null, 'department_id', $errors);
        $positionId = $this->optionalId($input['position_id'] ?? null, 'position_id', $errors);
        if ($errors === [] && !$this->employees->assignmentExists($departmentId, $positionId)) {
            $errors[] = 'department_id';
            $errors[] = 'position_id';
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Check the employee details and try again.', [], array_values(array_unique($errors)));
        }

        $data = [
            'employee_number' => trim((string) $input['employee_number']),
            'first_name' => trim((string) $input['first_name']),
            'middle_name' => trim((string) ($input['middle_name'] ?? '')) ?: null,
            'last_name' => trim((string) $input['last_name']),
            'email' => $email === '' ? null : $email,
            'phone' => $phone === '' ? null : $phone,
            'sex' => $sex,
            'birthday' => $birthday === '' ? null : $birthday,
            'civil_status' => $civilStatus,
            'department_id' => $departmentId,
            'position_id' => $positionId,
            'hire_date' => $hireDate,
            'employment_status' => $status,
            'pay_type' => $payType,
            'base_rate_php' => (float) $baseRate,
            'allowance_php' => (float) $allowance,
        ];
        try {
            if (!$this->employees->updateDetails((int) $employeeId, $data)) {
                return ApiResponse::json('not-found', 'Employee not found.');
            }
        } catch (\RuntimeException $exception) {
            return ApiResponse::json('error', $exception->getMessage(), [], ['email']);
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'That employee number or email is already in use.', [], ['employee_number', 'email']);
            }
            error_log('Employee details update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'Employee details could not be saved.');
        }
        $this->audit->record($actor['id'], 'update-details', 'employee', (int) $employeeId, [
            'changed_fields' => array_keys($data),
        ]);
        return ApiResponse::json('success', 'Employee details updated.', [
            'employee_id' => (int) $employeeId,
        ]);
    }

    public function updateCompensation(array $input): string
    {
        $actor = $this->access->userFor(['admin', 'hr']);
        if ($actor === null) {
            return $this->access->errorFor(['admin', 'hr'], 'Admin or HR access required.');
        }

        $employeeId = filter_var($input['employee_id'] ?? null, FILTER_VALIDATE_INT);
        $payType = (string) ($input['pay_type'] ?? '');
        $baseRate = $input['base_rate'] ?? null;
        $allowance = $input['allowance'] ?? null;
        $errors = [];
        if ($employeeId === false || $employeeId < 1) {
            $errors[] = 'employee_id';
        }
        if (!in_array($payType, ['hourly', 'daily', 'monthly'], true)) {
            $errors[] = 'pay_type';
        }
        foreach (['base_rate' => $baseRate, 'allowance' => $allowance] as $field => $value) {
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 1000000000) {
                $errors[] = $field;
            }
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Enter a valid pay type, base rate, and allowance.', [], $errors);
        }

        $existing = $this->employees->compensation($employeeId);
        if ($existing === null) {
            return ApiResponse::json('not-found', 'Employee not found.');
        }

        $baseRate = (float) $baseRate;
        $allowance = (float) $allowance;
        try {
            $this->employees->updateCompensation($employeeId, $payType, $baseRate, $allowance);
        } catch (PDOException $exception) {
            error_log('Employee compensation update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The employee pay details could not be saved.');
        }

        $this->audit->record($actor['id'], 'update-compensation', 'employee', $employeeId, [
            'previous_pay_type' => $existing['pay_type'],
            'pay_type' => $payType,
            'previous_base_rate' => (float) $existing['base_rate_php'],
            'base_rate' => $baseRate,
            'previous_allowance' => (float) $existing['allowance_php'],
            'allowance' => $allowance,
        ]);
        return ApiResponse::json('success', 'Employee pay details updated.', [
            'employee_id' => $employeeId,
        ]);
    }

    private function optionalId(mixed $value, string $field, array &$errors): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            $errors[] = $field;
            return null;
        }
        return $id;
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
