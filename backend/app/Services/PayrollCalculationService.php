<?php

declare(strict_types=1);

namespace Payroll\Services;

use InvalidArgumentException;
use DateTimeImmutable;

/**
 * Combines wages, attendance intervals, holiday rates, NSD, overtime, and deductions.
 *
 * This service has no persistence or HTTP dependencies, so each payroll rule can
 * be exercised with plain arrays in unit tests.
 */
final class PayrollCalculationService
{
    /**
     * @param array $employee pay_type, base_rate_php, allowance_php
     * @param array $attendance rows with started_at, ended_at, is_rest_day
     * @param array $holidays rows with holiday_date, holiday_type, multiplier
     * @param array $deductions rows with code, name, amount_php
     * @param array $rates overtime_multiplier, night_shift_differential_rate,
     *                     monthly_hours_divisor, regular_hours_per_day
     */
    public function calculate(
        array $employee,
        array $attendance,
        array $holidays,
        array $deductions,
        array $rates
    ): array {
        $payType = (string) ($employee['pay_type'] ?? '');
        $baseRate = (float) ($employee['base_rate_php'] ?? 0);
        $allowance = (float) ($employee['allowance_php'] ?? 0);
        $overtimeMultiplier = (float) ($rates['overtime_multiplier'] ?? 1.25);
        $nightRate = (float) ($rates['night_shift_differential_rate'] ?? 0.10);
        $monthlyHours = (float) ($rates['monthly_hours_divisor'] ?? 176.0);
        $regularHours = (float) ($rates['regular_hours_per_day'] ?? 8.0);

        if (!in_array($payType, ['hourly', 'daily', 'monthly'], true)) {
            throw new InvalidArgumentException('pay_type must be hourly, daily, or monthly.');
        }
        if ($baseRate < 0 || $allowance < 0 || $overtimeMultiplier < 0 || $nightRate < 0
            || $monthlyHours <= 0 || $regularHours <= 0) {
            throw new InvalidArgumentException('Rates, allowance, and payroll settings must be non-negative.');
        }

        $hourlyRate = match ($payType) {
            'hourly' => $baseRate,
            'daily' => $baseRate / $regularHours,
            'monthly' => $baseRate / $monthlyHours,
        };
        $holidayCalendar = [];
        foreach ($holidays as $holiday) {
            $holidayCalendar[$holiday['holiday_date']] = [
                'type' => $holiday['holiday_type'],
                'multiplier' => (float) $holiday['multiplier'],
            ];
        }

        $regularMinutes = 0;
        $basicPay = 0.0;
        $overtimePay = 0.0;
        $holidayPremium = 0.0;
        $nightDifferential = 0.0;
        $restDayPremium = 0.0;
        $workedHours = 0.0;
        $overtimeHours = 0.0;

        foreach ($attendance as $record) {
            $start = $this->parseTimestamp($record['started_at'] ?? null);
            $end = $this->parseTimestamp($record['ended_at'] ?? null);
            if ($start === null || $end === null) {
                // Older attendance imports without timestamps retain basic-hour support.
                $legacyHours = max(0.0, (float) ($record['worked_hours'] ?? 0));
                $legacyOvertime = max(0.0, (float) ($record['overtime_hours'] ?? 0));
                $regularMinutes += (int) round(max(0.0, $legacyHours - $legacyOvertime) * 60);
                if ($payType !== 'monthly') {
                    $basicPay += max(0.0, $legacyHours - $legacyOvertime) * $hourlyRate;
                }
                $workedHours += max(0.0, $legacyHours - $legacyOvertime);
                $overtimeHours += $legacyOvertime;
                $overtimePay += $legacyOvertime * $hourlyRate * $overtimeMultiplier;
                continue;
            }
            if ($end <= $start) {
                throw new InvalidArgumentException('Attendance end timestamp must be after its start timestamp.');
            }

            $breakStart = $this->parseTimestamp($record['break_started_at'] ?? null);
            $breakEnd = $this->parseTimestamp($record['break_ended_at'] ?? null);
            if (($breakStart === null) !== ($breakEnd === null)) {
                throw new InvalidArgumentException('Attendance break timestamps must include both start and end.');
            }
            if ($breakStart !== null && $breakEnd !== null) {
                if ($breakStart < $start || $breakEnd <= $breakStart || $breakEnd > $end) {
                    throw new InvalidArgumentException('Attendance break must fall within the shift.');
                }
            } else {
                $breakMinutes = max(0, (int) ($record['unpaid_break_minutes'] ?? 0));
                $shiftDurationMinutes = (int) (($end->getTimestamp() - $start->getTimestamp()) / 60);
                $breakMinutes = min($breakMinutes, $shiftDurationMinutes);
                if ($breakMinutes > 0) {
                    $breakOffsetMinutes = min(240, $shiftDurationMinutes - $breakMinutes);
                    $breakStart = $start->modify("+{$breakOffsetMinutes} minutes");
                    $breakEnd = $breakStart->modify("+{$breakMinutes} minutes");
                }
            }

            $shiftMinutes = 0;
            $cursor = $start;
            $restDay = !empty($record['is_rest_day']);
            while ($cursor < $end) {
                $next = min($cursor->modify('+1 minute')->getTimestamp(), $end->getTimestamp());
                if ($breakStart !== null && $breakEnd !== null
                    && $cursor >= $breakStart && $cursor < $breakEnd) {
                    $cursor = $breakEnd;
                    continue;
                }
                $minuteFraction = ($next - $cursor->getTimestamp()) / 60;
                $date = $cursor->format('Y-m-d');
                $holiday = $holidayCalendar[$date] ?? ['type' => null, 'multiplier' => 1.0];
                $holidayMultiplier = $holiday['multiplier'];
                $restMultiplier = $restDay ? 1.30 : 1.0;
                $combinedMultiplier = $holidayMultiplier * $restMultiplier;
                $isNightHour = (int) $cursor->format('G') >= 22 || (int) $cursor->format('G') < 6;

                if ($shiftMinutes >= $regularHours * 60) {
                    $overtimeHours += $minuteFraction / 60;
                    $overtimePay += $hourlyRate * $overtimeMultiplier * $combinedMultiplier * ($minuteFraction / 60);
                    if ($isNightHour) {
                        $nightDifferential += $hourlyRate * $combinedMultiplier * $nightRate * ($minuteFraction / 60);
                    }
                } else {
                    $regularMinutes += (int) round($minuteFraction);
                    if ($payType !== 'monthly') {
                        $basicPay += $hourlyRate * ($minuteFraction / 60);
                    }
                    $workedHours += $minuteFraction / 60;
                    if ($holidayMultiplier > 1.0) {
                        $holidayPremium += $hourlyRate * ($holidayMultiplier - 1.0)
                            * ($minuteFraction / 60);
                    }
                    if ($restDay) {
                        $restDayPremium += $hourlyRate * ($restMultiplier - 1.0)
                            * $holidayMultiplier * ($minuteFraction / 60);
                    }
                    if ($isNightHour) {
                        $nightDifferential += $hourlyRate * $combinedMultiplier * $nightRate
                            * ($minuteFraction / 60);
                    }
                }

                $shiftMinutes += (int) round($minuteFraction);
                $cursor = (new DateTimeImmutable())->setTimestamp($next);
            }
        }

        if ($payType === 'monthly') {
            $basicPay = $baseRate;
        }

        $normalizedDeductions = [];
        $deductionTotal = 0.0;
        foreach ($deductions as $deduction) {
            $amount = round((float) ($deduction['amount_php'] ?? 0), 2);
            if ($amount < 0) {
                throw new InvalidArgumentException('Deduction amounts cannot be negative.');
            }
            $deductionTotal += $amount;
            $normalizedDeductions[] = [
                'code' => (string) ($deduction['code'] ?? ''),
                'name' => (string) ($deduction['name'] ?? ''),
                'amount_php' => $amount,
            ];
        }

        $basicPay = round($basicPay, 2);
        $overtimePay = round($overtimePay, 2);
        $holidayPremium = round($holidayPremium, 2);
        $nightDifferential = round($nightDifferential, 2);
        $restDayPremium = round($restDayPremium, 2);
        $allowancePay = round($allowance, 2);
        $deductionTotal = round($deductionTotal, 2);
        $grossPay = round(
            $basicPay + $overtimePay + $holidayPremium + $nightDifferential
            + $restDayPremium + $allowancePay,
            2
        );

        return [
            'worked_hours' => round($workedHours + $overtimeHours, 4),
            'regular_hours' => round($regularMinutes / 60, 4),
            'overtime_hours' => round($overtimeHours, 4),
            'basic_pay_php' => $basicPay,
            'overtime_pay_php' => $overtimePay,
            'holiday_premium_php' => $holidayPremium,
            'night_shift_differential_php' => $nightDifferential,
            'rest_day_premium_php' => $restDayPremium,
            'allowance_php' => $allowancePay,
            'gross_pay_php' => $grossPay,
            'total_deductions_php' => $deductionTotal,
            'net_pay_php' => round(max(0.0, $grossPay - $deductionTotal), 2),
            'deductions' => $normalizedDeductions,
        ];
    }

    private function parseTimestamp(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new InvalidArgumentException('Attendance timestamps must be valid date-time values.');
        }
    }
}
