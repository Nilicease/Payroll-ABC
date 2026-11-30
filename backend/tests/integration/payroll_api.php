<?php

declare(strict_types=1);

require_once __DIR__ . '/LiveApiEnvironment.php';

function assertLiveApi(bool $condition, string $case, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException("{$case} failed: {$reason}");
    }
}

function printLivePass(string $case, string $description): void
{
    echo "{$case}: PASS — {$description}\n";
}

$api = new LiveApiEnvironment(dirname(__DIR__, 2));
$login = $api->request('POST', '/login', [
    'email' => 'root@admin.com',
    'password' => 'admin1234',
]);
assertLiveApi($login['http'] === 200, 'API-AUTH', 'administrator login works');
$adminSession = $login['cookie'];

$employee = $api->request('POST', '/employees', [
    'employee_number' => 'LIVE-EMP-001',
    'first_name' => 'Live',
    'last_name' => 'Tester',
    'hire_date' => '2026-01-01',
    'pay_type' => 'monthly',
    'base_rate' => '10000',
    'allowance' => '500',
], $adminSession);
assertLiveApi($employee['http'] === 200, 'API-EMP', 'employee create route succeeds');
$employeeId = (int) $employee['body']['data']['id'];
printLivePass('API-EMP', 'employee creation through HTTP');

$period = $api->request('POST', '/payroll/periods', [
    'name' => 'Live test period',
    'period_type' => 'semimonthly',
    'start_date' => '2026-11-01',
    'end_date' => '2026-11-15',
], $adminSession);
assertLiveApi($period['http'] === 200, 'API-PERIOD', 'period creation succeeds');
$periodId = (int) $period['body']['data']['id'];
printLivePass('API-PERIOD', 'payroll period creation through HTTP');
$periodList = $api->request('GET', '/payroll/periods', null, $adminSession);
assertLiveApi($periodList['http'] === 200, 'API-PERIOD', 'period listing route succeeds');

$attendance = $api->request('POST', '/attendance', [
    'employee_id' => $employeeId,
    'attendance_date' => '2026-11-02',
    'time_in' => '08:30',
    'time_out' => '17:00',
    'unpaid_break_minutes' => 60,
    'unpaid_break_start' => '12:30',
    'unpaid_break_end' => '13:30',
], $adminSession);
assertLiveApi($attendance['http'] === 200, 'API-ATTENDANCE', 'attendance route succeeds');
assertLiveApi($attendance['body']['data']['status'] === 'Late', 'API-ATTENDANCE', 'late attendance classification is returned');
assertLiveApi($attendance['body']['data']['worked_hours'] === 7.5, 'API-ATTENDANCE', 'worked hours exclude unpaid break');
$attendanceList = $api->request('GET', "/attendance?employee_id={$employeeId}", null, $adminSession);
assertLiveApi($attendanceList['http'] === 200, 'API-ATTENDANCE', 'attendance history route succeeds');
printLivePass('API-ATTENDANCE', 'attendance recording and business rules through HTTP');

$processed = $api->request('POST', '/payroll/process', ['period_id' => $periodId], $adminSession);
assertLiveApi($processed['http'] === 200, 'API-PAYROLL', 'payroll process route succeeds');
assertLiveApi($processed['body']['data']['employee_count'] === 1, 'API-PAYROLL', 'active employee is processed');

$register = $api->request('GET', "/payroll/register?period_id={$periodId}", null, $adminSession);
$record = $register['body']['data']['records'][0] ?? null;
assertLiveApi(is_array($record), 'API-PAYROLL', 'payroll register returns saved record');
assertLiveApi(
    (float) ($record['gross_pay_php'] ?? -1) === 10500.0,
    'API-PAYROLL',
    'gross pay is returned in PHP: ' . json_encode($record)
);
assertLiveApi(
    (float) ($record['net_pay_php'] ?? -1) === 9550.0,
    'API-PAYROLL',
    'net pay subtracts PHP-denominated deductions: ' . json_encode($record)
);
printLivePass('API-PAYROLL', 'processing and payroll register through HTTP');

$holiday = $api->request('POST', '/holidays', [
    'name' => 'Live regular holiday',
    'holiday_date' => '2026-12-25',
    'holiday_type' => 'regular',
], $adminSession);
assertLiveApi($holiday['http'] === 200, 'API-HOLIDAY', 'admin can configure a holiday');
assertLiveApi((float) $holiday['body']['data']['multiplier'] === 2.0, 'API-HOLIDAY', 'regular holiday defaults to 2x');
$holidayList = $api->request('GET', '/holidays', null, $adminSession);
assertLiveApi(count($holidayList['body']['data']['holidays']) === 1, 'API-HOLIDAY', 'configured holiday is listed');

$overnightAttendance = $api->request('POST', '/attendance', [
    'employee_id' => $employeeId,
    'attendance_date' => '2026-12-24',
    'time_in' => '22:00',
    'time_out' => '06:00',
    'unpaid_break_minutes' => 0,
    'scheduled_start' => '22:00',
], $adminSession);
assertLiveApi($overnightAttendance['http'] === 200, 'API-HOLIDAY', 'overnight attendance can be recorded');
assertLiveApi($overnightAttendance['body']['data']['status'] === 'Present', 'API-HOLIDAY', 'scheduled night shift is not misclassified as late');

$holidayPeriod = $api->request('POST', '/payroll/periods', [
    'name' => 'Live holiday test period',
    'period_type' => 'weekly',
    'start_date' => '2026-12-24',
    'end_date' => '2026-12-25',
], $adminSession);
assertLiveApi($holidayPeriod['http'] === 200, 'API-HOLIDAY', 'holiday payroll period can be created');
$holidayPeriodId = (int) $holidayPeriod['body']['data']['id'];
$holidayProcessed = $api->request(
    'POST',
    '/payroll/process',
    ['period_id' => $holidayPeriodId],
    $adminSession
);
assertLiveApi($holidayProcessed['http'] === 200, 'API-HOLIDAY', 'cross-midnight holiday payroll can be processed');
$holidayRegister = $api->request(
    'GET',
    "/payroll/register?period_id={$holidayPeriodId}",
    null,
    $adminSession
);
$holidayRecord = $holidayRegister['body']['data']['records'][0] ?? null;
assertLiveApi(is_array($holidayRecord), 'API-HOLIDAY', 'holiday payroll record is returned');
assertLiveApi((float) $holidayRecord['holiday_premium_php'] === 340.91, 'API-HOLIDAY', 'only holiday-date hours receive the holiday premium');
assertLiveApi((float) $holidayRecord['night_shift_differential_php'] === 79.55, 'API-HOLIDAY', 'NSD combines with the applicable holiday rate');
assertLiveApi((float) $holidayRecord['gross_pay_php'] === 10920.46, 'API-HOLIDAY', 'holiday and night-shift premiums reconcile with gross pay');
printLivePass('API-HOLIDAY', 'configurable holiday rates and cross-midnight payroll through HTTP');

$payslip = $api->request(
    'GET',
    "/payslip?employee_id={$employeeId}&period_id={$periodId}",
    null,
    $adminSession
);
assertLiveApi($payslip['http'] === 200, 'API-PAYSLIP', 'saved payslip is returned');
assertLiveApi(count($payslip['body']['data']['payslip']['deductions']) === 4, 'API-PAYSLIP', 'deductions are listed separately');
printLivePass('API-PAYSLIP', 'payslip reads saved payroll and deduction records');

$remittance = $api->request('GET', "/reports/remittance?period_id={$periodId}", null, $adminSession);
assertLiveApi($remittance['http'] === 200, 'API-REPORTS', 'remittance report route succeeds');
assertLiveApi(count($remittance['body']['data']['remittance']) === 4, 'API-REPORTS', 'remittance groups statutory deductions');
$attendanceReport = $api->request('GET', '/reports/attendance', null, $adminSession);
assertLiveApi($attendanceReport['http'] === 200, 'API-REPORTS', 'attendance report route succeeds');
$departmentReport = $api->request(
    'GET',
    "/reports/department-cost?period_id={$periodId}",
    null,
    $adminSession
);
assertLiveApi($departmentReport['http'] === 200, 'API-REPORTS', 'department report route succeeds');
$audit = $api->request('GET', '/audit', null, $adminSession);
assertLiveApi($audit['http'] === 200, 'API-AUDIT', 'audit endpoint is administrator-only and accessible to admin');
printLivePass('API-REPORTS', 'remittance, attendance, and department reports through HTTP');

$approved = $api->request('POST', '/payroll/approve', ['period_id' => $periodId], $adminSession);
assertLiveApi($approved['http'] === 200, 'API-LIFECYCLE', 'pending payroll can be approved');
$released = $api->request('POST', '/payroll/release', ['period_id' => $periodId], $adminSession);
assertLiveApi($released['http'] === 200, 'API-LIFECYCLE', 'approved payroll can be released');
$locked = $api->request('POST', '/payroll/process', ['period_id' => $periodId], $adminSession);
assertLiveApi($locked['http'] === 422, 'API-LIFECYCLE', 'released payroll cannot be reprocessed');
printLivePass('API-LIFECYCLE', 'approve, release, and released-period lock');

$employeeStatus = $api->request('POST', '/employees/status', [
    'employee_id' => $employeeId,
    'employment_status' => 'inactive',
], $adminSession);
assertLiveApi($employeeStatus['http'] === 200, 'API-STATUS', 'employee status can be deactivated');

$user = $api->request('POST', '/users', [
    'email' => 'live-status@example.test',
    'password' => 'LiveStatus123!',
    'role' => 'employee',
], $adminSession);
assertLiveApi($user['http'] === 200, 'API-STATUS', 'admin can create account for status check');
$userId = (int) $user['body']['data']['id'];
$userStatus = $api->request('POST', '/users/status', [
    'user_id' => $userId,
    'status' => 'inactive',
], $adminSession);
assertLiveApi($userStatus['http'] === 200, 'API-STATUS', 'user account can be deactivated');
$inactiveLogin = $api->request('POST', '/login', [
    'email' => 'live-status@example.test',
    'password' => 'LiveStatus123!',
]);
assertLiveApi($inactiveLogin['http'] === 401, 'API-STATUS', 'deactivated account cannot log in');
printLivePass('API-STATUS', 'employee and user status endpoints through HTTP');

echo "All live API workflow cases passed.\n";
