<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/Business/AttendanceCalculator.php';
require_once __DIR__ . '/../../app/Services/PayrollCalculationService.php';

use Payroll\Business\AttendanceCalculator;
use Payroll\Services\PayrollCalculationService;

function assertSameValue(mixed $expected, mixed $actual, string $testName): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            "{$testName} failed: expected " . var_export($expected, true)
            . ', got ' . var_export($actual, true)
        );
    }
}

$attendanceCalculator = new AttendanceCalculator();
$present = $attendanceCalculator->calculate('2026-11-01', '08:00', '17:00');
assertSameValue(8.0, $present['worked_hours'], 'One-hour unpaid break');
assertSameValue('Present', $present['status'], 'On-time attendance status');

$late = $attendanceCalculator->calculate('2026-11-01', '08:30', '17:00');
assertSameValue(30, $late['tardiness_minutes'], 'Late minutes');
assertSameValue('Late', $late['status'], 'Late attendance status');

$overtime = $attendanceCalculator->calculate('2026-11-01', '07:30', '17:30');
assertSameValue(9.0, $overtime['worked_hours'], 'Overtime worked hours');
assertSameValue(1.0, $overtime['overtime_hours'], 'Overtime hours');
assertSameValue('Overtime', $overtime['status'], 'Overtime attendance status');

$overnight = $attendanceCalculator->calculate('2026-12-24', '22:00', '06:00', 0);
assertSameValue('2026-12-24 22:00:00', $overnight['started_at'], 'Overnight start timestamp');
assertSameValue('2026-12-25 06:00:00', $overnight['ended_at'], 'Overnight end timestamp');
assertSameValue(8.0, $overnight['worked_hours'], 'Overnight worked hours');

$shiftWithBreak = $attendanceCalculator->calculate(
    '2026-11-01',
    '08:00',
    '17:00',
    60,
    '08:00',
    0,
    8.0,
    '12:30',
    '13:30'
);
assertSameValue('2026-11-01 12:30:00', $shiftWithBreak['break_started_at'], 'Unpaid break start timestamp');
assertSameValue('2026-11-01 13:30:00', $shiftWithBreak['break_ended_at'], 'Unpaid break end timestamp');
assertSameValue(8.0, $shiftWithBreak['worked_hours'], 'Exact unpaid break duration is excluded');

$absent = $attendanceCalculator->calculate('2026-11-01', null, null);
assertSameValue('Absent', $absent['status'], 'Absent attendance status');

$calculator = new PayrollCalculationService();
$employee = ['pay_type' => 'daily', 'base_rate_php' => 800.0, 'allowance_php' => 0.0];
$deductions = [];
$rates = [
    'overtime_multiplier' => 1.25,
    'night_shift_differential_rate' => 0.10,
    'monthly_hours_divisor' => 176.0,
    'regular_hours_per_day' => 8.0,
];

$ordinaryNight = $calculator->calculate($employee, [[
    'started_at' => '2026-11-01 22:00:00',
    'ended_at' => '2026-11-02 06:00:00',
]], [], $deductions, $rates);
assertSameValue(800.0, $ordinaryNight['basic_pay_php'], 'Night shift daily basic pay');
assertSameValue(80.0, $ordinaryNight['night_shift_differential_php'], '10% NSD for eight hours');
assertSameValue(880.0, $ordinaryNight['gross_pay_php'], 'Daily basic plus night differential');

$nightWindow = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-11-01 21:00:00',
        'ended_at' => '2026-11-01 23:00:00',
        'unpaid_break_minutes' => 0,
    ]],
    [],
    [],
    $rates
);
assertSameValue(10.0, $nightWindow['night_shift_differential_php'], 'Only the 22:00-23:00 hour gets NSD');

$nightBreak = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-11-01 22:00:00',
        'ended_at' => '2026-11-02 06:00:00',
        'break_started_at' => '2026-11-02 02:00:00',
        'break_ended_at' => '2026-11-02 03:00:00',
    ]],
    [],
    [],
    $rates
);
assertSameValue(700.0, $nightBreak['basic_pay_php'], 'Unpaid break is excluded from basic worked time');
assertSameValue(70.0, $nightBreak['night_shift_differential_php'], 'Unpaid break is excluded from NSD hours');

$holidayNight = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-24 22:00:00',
        'ended_at' => '2026-12-25 06:00:00',
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'regular',
        'multiplier' => 2.0,
    ]],
    [],
    $rates
);
assertSameValue(600.0, $holidayNight['holiday_premium_php'], 'Holiday premium on six holiday hours');
assertSameValue(140.0, $holidayNight['night_shift_differential_php'], 'NSD changes at midnight holiday boundary');
assertSameValue(1540.0, $holidayNight['gross_pay_php'], 'Overnight shift total uses per-date rates');

$doubleHoliday = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-25 08:00:00',
        'ended_at' => '2026-12-25 16:00:00',
        'unpaid_break_minutes' => 0,
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'double_regular',
        'multiplier' => 3.0,
    ]],
    [],
    $rates
);
assertSameValue(1600.0, $doubleHoliday['holiday_premium_php'], 'Double regular holiday premium is 300% total');
assertSameValue(2400.0, $doubleHoliday['gross_pay_php'], 'Double regular holiday total pay');

$doubleSpecialHoliday = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-25 08:00:00',
        'ended_at' => '2026-12-25 16:00:00',
        'unpaid_break_minutes' => 0,
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'double_special_non_working',
        'multiplier' => 1.5,
    ]],
    [],
    $rates
);
assertSameValue(400.0, $doubleSpecialHoliday['holiday_premium_php'], 'Double special holiday premium is 150% total');
assertSameValue(1200.0, $doubleSpecialHoliday['gross_pay_php'], 'Double special holiday total pay');

$specialNonWorking = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-25 08:00:00',
        'ended_at' => '2026-12-25 16:00:00',
        'unpaid_break_minutes' => 0,
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'special_non_working',
        'multiplier' => 1.3,
    ]],
    [],
    $rates
);
assertSameValue(240.0, $specialNonWorking['holiday_premium_php'], 'Special non-working premium is 130% total');
assertSameValue(1040.0, $specialNonWorking['gross_pay_php'], 'Special non-working total pay');

$specialWorkingDay = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-25 08:00:00',
        'ended_at' => '2026-12-25 16:00:00',
        'unpaid_break_minutes' => 0,
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'special_working',
        'multiplier' => 1.0,
    ]],
    [],
    $rates
);
assertSameValue(0.0, $specialWorkingDay['holiday_premium_php'], 'Special working day is paid as ordinary work');
assertSameValue(800.0, $specialWorkingDay['gross_pay_php'], 'Special working day ordinary-rate pay');

$restHolidayNight = $calculator->calculate(
    ['pay_type' => 'hourly', 'base_rate_php' => 100.0, 'allowance_php' => 0.0],
    [[
        'started_at' => '2026-12-25 22:00:00',
        'ended_at' => '2026-12-26 06:00:00',
        'is_rest_day' => 1,
    ]],
    [[
        'holiday_date' => '2026-12-25',
        'holiday_type' => 'regular',
        'multiplier' => 2.0,
    ]],
    [],
    $rates
);
assertSameValue(300.0, $restHolidayNight['rest_day_premium_php'], 'Holiday/rest multiplier composition');
assertSameValue(130.0, $restHolidayNight['night_shift_differential_php'], 'Night differential over holiday/rest rate');
assertSameValue(1430.0, $restHolidayNight['gross_pay_php'], 'Combined holiday, rest-day, and NSD rate');

$monthlyWithAbsence = $calculator->calculate(
    ['pay_type' => 'monthly', 'base_rate_php' => 10000.0, 'allowance_php' => 0.0],
    [
        [
            'attendance_date' => '2026-11-02',
            'status' => 'Absent',
            'work_type_pays_when_unworked' => 0,
        ],
        [
            'attendance_date' => '2026-11-03',
            'status' => 'Absent',
            'work_type_pays_when_unworked' => 1,
        ],
    ],
    [],
    [],
    $rates,
    ['period_type' => 'monthly', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']
);
assertSameValue(9545.45, $monthlyWithAbsence['basic_pay_php'], 'Monthly pay deducts only unpaid recorded absences');

$dailyPaidLeave = $calculator->calculate(
    ['pay_type' => 'daily', 'base_rate_php' => 800.0, 'allowance_php' => 0.0],
    [[
        'attendance_date' => '2026-11-02',
        'status' => 'Absent',
        'work_type_pays_when_unworked' => 1,
    ]],
    [],
    [],
    $rates,
    ['period_type' => 'monthly', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30']
);
assertSameValue(800.0, $dailyPaidLeave['basic_pay_php'], 'Daily-paid employee receives configured paid leave');

echo "All attendance and payroll calculation tests passed.\n";
