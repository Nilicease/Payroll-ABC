<?php

declare(strict_types=1);

namespace Payroll\Services;

use Payroll\Business\AttendanceCalculator;
use Payroll\Repositories\AttendanceRepository;

/**
 * Coordinates attendance rules and storage without knowing about HTTP.
 */
final class AttendanceService
{
    public function __construct(
        private AttendanceCalculator $calculator,
        private AttendanceRepository $repository
    ) {
    }

    public function record(array $input): array
    {
        $employeeId = (int) ($input['employee_id'] ?? 0);
        $date = trim((string) ($input['attendance_date'] ?? ''));
        if ($employeeId < 1 || $date === '') {
            throw new \InvalidArgumentException('Employee and attendance date are required.');
        }
        if (!$this->repository->employeeExists($employeeId)) {
            throw new \InvalidArgumentException('Employee not found.');
        }

        $rawTypeId = $input['attendance_type_id'] ?? null;
        if ($rawTypeId === null || $rawTypeId === '') {
            $type = $this->repository->attendanceTypeByName(
                !empty($input['is_rest_day']) ? 'Rest day' : 'Regular workday'
            );
        } else {
            $typeId = filter_var($rawTypeId, FILTER_VALIDATE_INT);
            $type = $typeId === false ? null : $this->repository->attendanceType($typeId);
        }
        if ($type === null || (int) $type['active'] !== 1) {
            throw new \InvalidArgumentException('Choose an active attendance type.');
        }

        $rawBreakMinutes = $input['unpaid_break_minutes'] ?? 60;
        $validatedBreakMinutes = filter_var($rawBreakMinutes, FILTER_VALIDATE_INT);
        if ($validatedBreakMinutes === false) {
            throw new \InvalidArgumentException('unpaid_break_minutes must be a whole number.');
        }
        $breakMinutes = $validatedBreakMinutes;
        $timeIn = trim((string) ($input['time_in'] ?? '')) ?: null;
        $timeOut = trim((string) ($input['time_out'] ?? '')) ?: null;
        $breakStart = trim((string) ($input['unpaid_break_start'] ?? '')) ?: null;
        $breakEnd = trim((string) ($input['unpaid_break_end'] ?? '')) ?: null;
        $shiftStart = trim((string) ($input['scheduled_start'] ?? '08:00'));
        $isRestDay = (int) $type['is_rest_day'] === 1;
        $calculation = $this->calculator->calculate(
            $date,
            $timeIn,
            $timeOut,
            $breakMinutes,
            $shiftStart,
            0,
            8.0,
            $breakStart,
            $breakEnd
        );
        $id = $this->repository->save(
            $employeeId,
            $date,
            $timeIn,
            $timeOut,
            $breakMinutes,
            $isRestDay,
            (int) $type['id'],
            $calculation['break_started_at'] ?? null,
            $calculation['break_ended_at'] ?? null,
            $calculation
        );

        return [
            'id' => $id,
            'employee_id' => $employeeId,
            'attendance_date' => $date,
            'attendance_type_id' => (int) $type['id'],
            'attendance_type_name' => $type['name'],
            'is_rest_day' => $isRestDay,
        ] + $calculation;
    }

    public function list(?int $employeeId = null): array
    {
        return $this->repository->list($employeeId);
    }

    public function attendanceTypes(bool $includeInactive = false): array
    {
        return $includeInactive
            ? $this->repository->allAttendanceTypes()
            : $this->repository->activeAttendanceTypes();
    }

    public function attendanceType(int $id): ?array
    {
        return $this->repository->attendanceType($id);
    }

    public function createAttendanceType(string $name, bool $paysWhenUnworked, bool $isRestDay): int
    {
        return $this->repository->createAttendanceType($name, $paysWhenUnworked, $isRestDay);
    }

    public function updateAttendanceType(
        int $id,
        string $name,
        bool $paysWhenUnworked,
        bool $isRestDay,
        bool $active
    ): bool {
        return $this->repository->updateAttendanceType($id, $name, $paysWhenUnworked, $isRestDay, $active);
    }

    public function deactivateAttendanceType(int $id): bool
    {
        return $this->repository->deactivateAttendanceType($id);
    }
}
