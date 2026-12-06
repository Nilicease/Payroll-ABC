<?php

declare(strict_types=1);

namespace Payroll\Controllers;

use InvalidArgumentException;
use PDOException;
use Payroll\Http\AccessControl;
use Payroll\Http\ApiResponse;
use Payroll\Repositories\AuditRepository;
use Payroll\Services\AttendanceService;
use Throwable;

/**
 * Manages the attendance classifications available for new records.
 */
final class AttendanceTypeController
{
    private const WRITE_ROLES = ['admin', 'hr'];
    private const READ_ROLES = ['admin', 'hr', 'manager'];

    public function __construct(
        private AttendanceService $attendance,
        private AccessControl $access,
        private AuditRepository $audit
    ) {
    }

    public function list(): string
    {
        if ($this->access->userFor(self::READ_ROLES) === null) {
            return $this->access->errorFor(self::READ_ROLES, 'Payroll staff access required.');
        }
        return ApiResponse::json('success', 'Attendance types retrieved.', [
            'attendance_types' => $this->attendance->attendanceTypes(),
        ]);
    }

    public function manageList(): string
    {
        if ($this->access->userFor(self::WRITE_ROLES) === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        return ApiResponse::json('success', 'Attendance types retrieved.', [
            'attendance_types' => $this->attendance->attendanceTypes(true),
        ]);
    }

    public function create(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        try {
            $type = $this->validate($input);
            $id = $this->attendance->createAttendanceType(
                $type['name'],
                $type['pays_when_unworked'],
                $type['is_rest_day']
            );
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'An attendance type with that name already exists.');
            }
            error_log('Attendance type creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The attendance type could not be saved.');
        } catch (Throwable $exception) {
            error_log('Attendance type creation failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The attendance type could not be saved.');
        }
        $this->audit->record($actor['id'], 'create', 'attendance_type', $id, $type);
        return ApiResponse::json('success', 'Attendance type created.', ['id' => $id]);
    }

    public function update(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose an attendance type to update.');
        }
        try {
            $type = $this->validate($input);
            if (!$type['active'] && count($this->attendance->attendanceTypes()) <= 1) {
                return ApiResponse::json('error', 'Keep at least one active attendance type.');
            }
            if (!$this->attendance->updateAttendanceType(
                $id,
                $type['name'],
                $type['pays_when_unworked'],
                $type['is_rest_day'],
                $type['active']
            )) {
                return ApiResponse::json('not-found', 'Attendance type not found.');
            }
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::json('error', $exception->getMessage());
        } catch (PDOException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                return ApiResponse::json('error', 'An attendance type with that name already exists.');
            }
            error_log('Attendance type update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The attendance type could not be saved.');
        } catch (Throwable $exception) {
            error_log('Attendance type update failed: ' . $exception->getMessage());
            return ApiResponse::json('internal-error', 'The attendance type could not be saved.');
        }
        $this->audit->record($actor['id'], 'update', 'attendance_type', $id, $type);
        return ApiResponse::json('success', 'Attendance type updated.');
    }

    public function delete(array $input): string
    {
        $actor = $this->access->userFor(self::WRITE_ROLES);
        if ($actor === null) {
            return $this->access->errorFor(self::WRITE_ROLES, 'Admin or HR access required.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return ApiResponse::json('error', 'Choose an attendance type to remove.');
        }
        $type = $this->attendance->attendanceType($id);
        if ($type === null || (int) $type['active'] !== 1) {
            return ApiResponse::json('not-found', 'Attendance type not found.');
        }
        if (count($this->attendance->attendanceTypes()) <= 1) {
            return ApiResponse::json('error', 'Keep at least one active attendance type.');
        }
        if (!$this->attendance->deactivateAttendanceType($id)) {
            return ApiResponse::json('not-found', 'Attendance type not found.');
        }
        $this->audit->record($actor['id'], 'deactivate', 'attendance_type', $id, [
            'name' => $type['name'],
        ]);
        return ApiResponse::json('success', 'Attendance type removed from the selection list.');
    }

    private function validate(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $paid = $this->booleanValue($input['pays_when_unworked'] ?? null);
        $restDay = $this->booleanValue($input['is_rest_day'] ?? null);
        $active = $this->booleanValue($input['active'] ?? true);
        if ($name === '' || strlen($name) > 60 || $paid === null || $restDay === null || $active === null) {
            throw new InvalidArgumentException('Enter a name and choose valid pay and rest-day settings.');
        }
        return [
            'name' => $name,
            'pays_when_unworked' => $paid,
            'is_rest_day' => $restDay,
            'active' => $active,
        ];
    }

    private function booleanValue(mixed $value): ?bool
    {
        if (in_array($value, [true, 1, '1'], true)) return true;
        if (in_array($value, [false, 0, '0'], true)) return false;
        return null;
    }
}
