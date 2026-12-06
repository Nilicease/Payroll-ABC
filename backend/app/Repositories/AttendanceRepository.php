<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;

/**
 * Database access for attendance records only.
 */
final class AttendanceRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function employeeExists(int $employeeId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM employees WHERE id = ?");
        $stmt->execute([$employeeId]);
        return $stmt->fetchColumn() !== false;
    }

    public function attendanceType(int $typeId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, pays_when_unworked, is_rest_day, active
            FROM attendance_types WHERE id = ?
        ");
        $stmt->execute([$typeId]);
        $type = $stmt->fetch();
        return $type ?: null;
    }

    public function attendanceTypeByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, pays_when_unworked, is_rest_day, active
            FROM attendance_types WHERE name = ?
        ");
        $stmt->execute([$name]);
        $type = $stmt->fetch();
        return $type ?: null;
    }

    public function activeAttendanceTypes(): array
    {
        return $this->pdo->query("
            SELECT id, name, pays_when_unworked, is_rest_day
            FROM attendance_types
            WHERE active = 1
            ORDER BY id
        ")->fetchAll();
    }

    public function allAttendanceTypes(): array
    {
        return $this->pdo->query("
            SELECT id, name, pays_when_unworked, is_rest_day, active
            FROM attendance_types
            ORDER BY id
        ")->fetchAll();
    }

    public function createAttendanceType(string $name, bool $paysWhenUnworked, bool $isRestDay): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO attendance_types (name, pays_when_unworked, is_rest_day)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$name, $paysWhenUnworked ? 1 : 0, $isRestDay ? 1 : 0]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateAttendanceType(
        int $id,
        string $name,
        bool $paysWhenUnworked,
        bool $isRestDay,
        bool $active
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE attendance_types
            SET name = ?, pays_when_unworked = ?, is_rest_day = ?, active = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            $name,
            $paysWhenUnworked ? 1 : 0,
            $isRestDay ? 1 : 0,
            $active ? 1 : 0,
            $id,
        ]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        $exists = $this->pdo->prepare("SELECT 1 FROM attendance_types WHERE id = ?");
        $exists->execute([$id]);
        return $exists->fetchColumn() !== false;
    }

    public function deactivateAttendanceType(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE attendance_types SET active = 0, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND active = 1
        ");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function save(
        int $employeeId,
        string $date,
        ?string $timeIn,
        ?string $timeOut,
        int $breakMinutes,
        bool $isRestDay,
        int $attendanceTypeId,
        ?string $breakStartedAt,
        ?string $breakEndedAt,
        array $calculation
    ): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO attendance_records (
                employee_id, attendance_date, time_in, time_out, unpaid_break_minutes,
                worked_hours, overtime_hours, tardiness_minutes, status, started_at, ended_at,
                break_started_at, break_ended_at, is_rest_day, attendance_type_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(employee_id, attendance_date) DO UPDATE SET
                time_in = excluded.time_in,
                time_out = excluded.time_out,
                unpaid_break_minutes = excluded.unpaid_break_minutes,
                worked_hours = excluded.worked_hours,
                overtime_hours = excluded.overtime_hours,
                tardiness_minutes = excluded.tardiness_minutes,
                status = excluded.status,
                started_at = excluded.started_at,
                ended_at = excluded.ended_at,
                break_started_at = excluded.break_started_at,
                break_ended_at = excluded.break_ended_at,
                is_rest_day = excluded.is_rest_day,
                attendance_type_id = excluded.attendance_type_id,
                corrected_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            $employeeId, $date, $timeIn, $timeOut, $breakMinutes,
            $calculation['worked_hours'], $calculation['overtime_hours'],
            $calculation['tardiness_minutes'], $calculation['status'],
            $calculation['started_at'] ?? null, $calculation['ended_at'] ?? null,
            $breakStartedAt, $breakEndedAt,
            $isRestDay ? 1 : 0,
            $attendanceTypeId,
        ]);

        $find = $this->pdo->prepare("SELECT id FROM attendance_records WHERE employee_id = ? AND attendance_date = ?");
        $find->execute([$employeeId, $date]);
        return (int) $find->fetchColumn();
    }

    public function list(?int $employeeId = null): array
    {
        $sql = "SELECT ar.*, e.employee_number, e.first_name, e.last_name,
                       at.name AS attendance_type_name,
                       at.pays_when_unworked AS attendance_type_pays_when_unworked
                FROM attendance_records ar
                JOIN employees e ON e.id = ar.employee_id
                LEFT JOIN attendance_types at ON at.id = ar.attendance_type_id";
        $params = [];
        if ($employeeId !== null) {
            $sql .= " WHERE ar.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY ar.attendance_date DESC, ar.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function hoursForEmployee(int $employeeId, string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(worked_hours), 0) AS worked,
                   COALESCE(SUM(overtime_hours), 0) AS overtime
            FROM attendance_records
            WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
        ");
        $stmt->execute([$employeeId, $startDate, $endDate]);
        return $stmt->fetch();
    }
}
