<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\OrganizationRepository;

/**
 * Role-protected department and position catalog endpoints.
 */
final class OrganizationController
{
    private const READ_ROLES = ['admin', 'hr', 'manager'];
    private const WRITE_ROLES = ['admin', 'hr'];

    public function __construct(
        private OrganizationRepository $organization,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function departments(): string
    {
        if ($this->access->userFor(self::READ_ROLES) === null) {
            return $this->access->errorFor(self::READ_ROLES, 'Payroll staff access required.');
        }
        return ApiResponse::json('success', 'Departments retrieved.', [
            'departments' => $this->organization->departments(),
        ]);
    }

    public function createDepartment(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }

        $name = trim((string) ($input['department_name'] ?? ''));
        $description = trim((string) ($input['descriptions'] ?? '')) ?: null;
        if ($name === '' || strlen($name) > 100 || ($description !== null && strlen($description) > 500)) {
            return ApiResponse::json('error', 'Enter a department name up to 100 characters and a description up to 500 characters.', [], ['department']);
        }
        if ($this->organization->departmentNameExists($name)) {
            return ApiResponse::json('error', 'A department with that name already exists.', [], ['department_name']);
        }

        try {
            $id = $this->organization->createDepartment($name, $description);
        } catch (PDOException $exception) {
            error_log('Department creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The department could not be saved.');
        }

        $this->audit->record($actor['id'], 'create', 'department', $id, [
            'department_name' => $name,
        ]);
        return ApiResponse::json('success', 'Department created.', ['id' => $id]);
    }

    public function updateDepartment(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($input['department_name'] ?? ''));
        $description = trim((string) ($input['descriptions'] ?? '')) ?: null;
        if (
            $id === false || $id < 1 || $name === '' || strlen($name) > 100
            || ($description !== null && strlen($description) > 500)
        ) {
            return ApiResponse::json('error', 'Enter a department name up to 100 characters and a description up to 500 characters.');
        }
        if ($this->organization->departmentNameExists($name, $id)) {
            return ApiResponse::json('error', 'A department with that name already exists.', [], ['department_name']);
        }
        try {
            if (!$this->organization->updateDepartment($id, $name, $description)) {
                return ApiResponse::json('not-found', 'Department not found.');
            }
        } catch (PDOException $exception) {
            error_log('Department update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The department could not be saved.');
        }
        $this->audit->record($actor['id'], 'update', 'department', $id, [
            'department_name' => $name,
        ]);
        return ApiResponse::json('success', 'Department updated.');
    }

    public function positions(): string
    {
        if ($this->access->userFor(self::READ_ROLES) === null) {
            return $this->access->errorFor(self::READ_ROLES, 'Payroll staff access required.');
        }
        return ApiResponse::json('success', 'Positions retrieved.', [
            'positions' => $this->organization->positions(),
        ]);
    }

    public function createPosition(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }

        $name = trim((string) ($input['position_name'] ?? ''));
        $rawDepartmentId = $input['department_id'] ?? null;
        $departmentId = null;
        $errors = [];
        if ($name === '' || strlen($name) > 100) {
            $errors[] = 'position_name';
        }
        if ($rawDepartmentId !== null && $rawDepartmentId !== '') {
            $parsedDepartmentId = filter_var($rawDepartmentId, FILTER_VALIDATE_INT);
            if ($parsedDepartmentId === false || $parsedDepartmentId < 1) {
                $errors[] = 'department_id';
            } else {
                $departmentId = $parsedDepartmentId;
                if (!$this->organization->departmentExists($departmentId)) {
                    $errors[] = 'department_id';
                }
            }
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Enter a valid position name and department.', [], $errors);
        }
        if ($this->organization->positionNameExists($name, $departmentId)) {
            return ApiResponse::json('error', 'That position already exists for the selected department.', [], ['position_name']);
        }

        try {
            $id = $this->organization->createPosition($name, $departmentId);
        } catch (PDOException $exception) {
            error_log('Position creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The position could not be saved.');
        }

        $this->audit->record($actor['id'], 'create', 'position', $id, [
            'position_name' => $name,
            'department_id' => $departmentId,
        ]);
        return ApiResponse::json('success', 'Position created.', ['id' => $id]);
    }

    public function updatePosition(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($input['position_name'] ?? ''));
        $rawDepartmentId = $input['department_id'] ?? null;
        $departmentId = null;
        $errors = [];
        if ($id === false || $id < 1) $errors[] = 'id';
        if ($name === '' || strlen($name) > 100) $errors[] = 'position_name';
        if ($rawDepartmentId !== null && $rawDepartmentId !== '') {
            $parsedDepartmentId = filter_var($rawDepartmentId, FILTER_VALIDATE_INT);
            if ($parsedDepartmentId === false || $parsedDepartmentId < 1) {
                $errors[] = 'department_id';
            } else {
                $departmentId = $parsedDepartmentId;
                if (!$this->organization->departmentExists($departmentId)) $errors[] = 'department_id';
            }
        }
        if ($errors !== []) {
            return ApiResponse::json('error', 'Enter a valid position name and department.', [], $errors);
        }
        if ($this->organization->positionNameExists($name, $departmentId, $id)) {
            return ApiResponse::json('error', 'That position already exists for the selected department.', [], ['position_name']);
        }
        try {
            if (!$this->organization->updatePosition($id, $name, $departmentId)) {
                return ApiResponse::json('not-found', 'Position not found.');
            }
        } catch (PDOException $exception) {
            error_log('Position update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The position could not be saved.');
        }
        $this->audit->record($actor['id'], 'update', 'position', $id, [
            'position_name' => $name,
            'department_id' => $departmentId,
        ]);
        return ApiResponse::json('success', 'Position updated.');
    }
}
