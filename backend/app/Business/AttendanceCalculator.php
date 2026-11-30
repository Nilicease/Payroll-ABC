<?php

declare(strict_types=1);

namespace Payroll\Business;

use InvalidArgumentException;

/**
 * Pure attendance rules. This class has no database, session, or HTTP concerns.
 */
final class AttendanceCalculator
{
    public function calculate(
        string $date,
        ?string $timeIn,
        ?string $timeOut,
        int $unpaidBreakMinutes = 60,
        string $shiftStart = '08:00',
        int $gracePeriodMinutes = 0,
        float $regularHoursPerDay = 8.0,
        ?string $unpaidBreakStart = null,
        ?string $unpaidBreakEnd = null
    ): array {
        if ($unpaidBreakMinutes < 0 || $gracePeriodMinutes < 0 || $regularHoursPerDay <= 0) {
            throw new InvalidArgumentException('Attendance settings must be non-negative.');
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$day || $day->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('attendance_date must use YYYY-MM-DD format.');
        }

        if ($timeIn === null || $timeIn === '' || $timeOut === null || $timeOut === '') {
            return [
                'worked_hours' => 0.0,
                'overtime_hours' => 0.0,
                'tardiness_minutes' => 0,
                'status' => 'Absent',
            ];
        }

        $in = $this->timeOnDate($day, $timeIn);
        $out = $this->timeOnDate($day, $timeOut);
        if ($out < $in) {
            $out = $out->modify('+1 day');
        }
        if ($out <= $in) {
            throw new InvalidArgumentException('time_out must be later than time_in.');
        }

        $breakStartedAt = null;
        $breakEndedAt = null;
        $deductedBreakMinutes = $unpaidBreakMinutes;
        if (($unpaidBreakStart === null) !== ($unpaidBreakEnd === null)) {
            throw new InvalidArgumentException('Both unpaid break start and end times are required.');
        }
        if ($unpaidBreakStart !== null && $unpaidBreakEnd !== null) {
            $breakStartedAt = $this->timeOnDate($day, $unpaidBreakStart);
            $breakEndedAt = $this->timeOnDate($day, $unpaidBreakEnd);
            if ($breakStartedAt < $in) {
                $breakStartedAt = $breakStartedAt->modify('+1 day');
            }
            if ($breakEndedAt <= $breakStartedAt) {
                $breakEndedAt = $breakEndedAt->modify('+1 day');
            }
            if ($breakStartedAt < $in || $breakEndedAt > $out) {
                throw new InvalidArgumentException('Unpaid break must fall within the attendance shift.');
            }
            $deductedBreakMinutes = (int) (($breakEndedAt->getTimestamp() - $breakStartedAt->getTimestamp()) / 60);
        }

        $worked = max(0.0, ($out->getTimestamp() - $in->getTimestamp()) / 3600 - $deductedBreakMinutes / 60);
        $shift = $this->timeOnDate($day, $shiftStart);
        $late = max(0, (int) ceil(($in->getTimestamp() - $shift->getTimestamp()) / 60) - $gracePeriodMinutes);
        $overtime = max(0.0, $worked - $regularHoursPerDay);

        return [
            'worked_hours' => round($worked, 2),
            'overtime_hours' => round($overtime, 2),
            'tardiness_minutes' => $late,
            'status' => $overtime > 0 ? 'Overtime' : ($late > 0 ? 'Late' : 'Present'),
            'started_at' => $in->format('Y-m-d H:i:s'),
            'ended_at' => $out->format('Y-m-d H:i:s'),
            'break_started_at' => $breakStartedAt?->format('Y-m-d H:i:s'),
            'break_ended_at' => $breakEndedAt?->format('Y-m-d H:i:s'),
        ];
    }

    private function timeOnDate(\DateTimeImmutable $day, string $time): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!H:i', $time);
        if (!$parsed || $parsed->format('H:i') !== $time) {
            throw new InvalidArgumentException('Times must use HH:MM 24-hour format.');
        }

        return $day->setTime((int) $parsed->format('H'), (int) $parsed->format('i'));
    }
}
