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

$activeWorkTypes = $api->request('GET', '/attendance-types', null, $adminSession);
$managedWorkTypes = $api->request('GET', '/attendance-types/manage', null, $adminSession);
assertLiveApi(
    $activeWorkTypes['http'] === 200
        && count($activeWorkTypes['body']['data']['attendance_types']) >= 5
        && $managedWorkTypes['http'] === 200
        && isset($managedWorkTypes['body']['data']['attendance_types'])
        && is_array($managedWorkTypes['body']['data']['attendance_types'])
        && count($managedWorkTypes['body']['data']['attendance_types']) >= 5,
    'API-ATTENDANCE-TYPES',
    'active and editable attendance types are available'
);
$createdWorkType = $api->request('POST', '/attendance-types', [
    'name' => 'Live custom work type',
    'pays_when_unworked' => false,
    'is_rest_day' => false,
], $adminSession);
assertLiveApi($createdWorkType['http'] === 200, 'API-ATTENDANCE-TYPES', 'work type can be created');
$workTypeId = (int) $createdWorkType['body']['data']['id'];
$updatedWorkType = $api->request('POST', '/attendance-types/update', [
    'id' => $workTypeId,
    'name' => 'Updated live work type',
    'pays_when_unworked' => true,
    'is_rest_day' => false,
    'active' => true,
], $adminSession);
assertLiveApi($updatedWorkType['http'] === 200, 'API-ATTENDANCE-TYPES', 'work type can be edited');
$deletedWorkType = $api->request('POST', '/attendance-types/delete', [
    'id' => $workTypeId,
], $adminSession);
assertLiveApi($deletedWorkType['http'] === 200, 'API-ATTENDANCE-TYPES', 'work type can be removed');
printLivePass('API-ATTENDANCE-TYPES', 'work type options can be listed, edited, and removed');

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
$prematureApproval = $api->request('POST', '/payroll/approve', ['period_id' => $periodId], $adminSession);
assertLiveApi(
    $prematureApproval['http'] === 422,
    'API-PERIOD',
    'unprocessed payroll cannot be approved'
);
$prematureReprocess = $api->request('POST', '/payroll/reprocess', ['period_id' => $periodId], $adminSession);
assertLiveApi(
    $prematureReprocess['http'] === 422,
    'API-PERIOD',
    'unprocessed payroll cannot be reprocessed'
);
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
foreach ([
    '2026-11-03',
    '2026-11-04',
    '2026-11-05',
    '2026-11-06',
    '2026-11-09',
    '2026-11-10',
    '2026-11-11',
    '2026-11-12',
    '2026-11-13',
] as $workday) {
    $dayRecord = $api->request('POST', '/attendance', [
        'employee_id' => $employeeId,
        'attendance_date' => $workday,
        'time_in' => '08:00',
        'time_out' => '17:00',
        'unpaid_break_minutes' => 60,
    ], $adminSession);
    assertLiveApi($dayRecord['http'] === 200, 'API-ATTENDANCE', "test attendance for {$workday} is saved");
}
printLivePass('API-ATTENDANCE', 'attendance recording and business rules through HTTP');

$processed = $api->request('POST', '/payroll/process', ['period_id' => $periodId], $adminSession);
assertLiveApi($processed['http'] === 200, 'API-PAYROLL', 'payroll process route succeeds');
assertLiveApi($processed['body']['data']['employee_count'] === 1, 'API-PAYROLL', 'active employee is processed');
assertLiveApi($processed['body']['data']['status'] === 'Processed', 'API-PAYROLL', 'processing returns the processed state');
$duplicateProcess = $api->request('POST', '/payroll/process', ['period_id' => $periodId], $adminSession);
assertLiveApi($duplicateProcess['http'] === 422, 'API-PAYROLL', 'processed period requires the reprocess action');
$reprocessed = $api->request('POST', '/payroll/reprocess', ['period_id' => $periodId], $adminSession);
assertLiveApi(
    $reprocessed['http'] === 200
        && $reprocessed['body']['data']['status'] === 'Processed',
    'API-PAYROLL',
    'processed payroll can be explicitly reprocessed'
);
$periodStates = $api->request('GET', '/payroll/periods', null, $adminSession);
$processedPeriod = array_values(array_filter(
    $periodStates['body']['data']['periods'],
    static fn (array $candidate): bool => (int) $candidate['id'] === $periodId
))[0] ?? null;
assertLiveApi(
    is_array($processedPeriod) && $processedPeriod['status'] === 'Processed',
    'API-PAYROLL',
    'processed status persists in the payroll-period list'
);

$register = $api->request('GET', "/payroll/register?period_id={$periodId}", null, $adminSession);
$record = $register['body']['data']['records'][0] ?? null;
assertLiveApi(is_array($record), 'API-PAYROLL', 'payroll register returns saved record');
assertLiveApi(
    (float) ($record['gross_pay_php'] ?? -1) === 5250.0,
    'API-PAYROLL',
    'semi-monthly pay includes half the monthly salary and allowance: ' . json_encode($record)
);
assertLiveApi(
    (float) ($record['net_pay_php'] ?? -1) === 4775.0,
    'API-PAYROLL',
    'semi-monthly deductions include half the monthly schedules: ' . json_encode($record)
);
printLivePass('API-PAYROLL', 'processing and payroll register through HTTP');

$holidaysBeforeCreate = $api->request('GET', '/holidays', null, $adminSession);
assertLiveApi(
    $holidaysBeforeCreate['http'] === 200 && $holidaysBeforeCreate['body']['data']['holidays'] === [],
    'API-HOLIDAY',
    'isolated test database starts without holidays: ' . json_encode($holidaysBeforeCreate['body'])
);
$holiday = $api->request('POST', '/holidays', [
    'name' => 'Live regular holiday',
    'holiday_date' => '2026-12-25',
    'holiday_type' => 'regular',
], $adminSession);
assertLiveApi(
    $holiday['http'] === 200,
    'API-HOLIDAY',
    'admin can configure a holiday: ' . json_encode($holiday['body'])
);
assertLiveApi((int) $holiday['body']['data']['multiplier_basis_points'] === 20000, 'API-HOLIDAY', 'regular holiday defaults to 200%');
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
assertLiveApi(
    (float) $holidayRecord['gross_pay_php'] === 2843.53,
    'API-HOLIDAY',
    'weekly base pay and holiday premiums reconcile with gross pay: ' . json_encode($holidayRecord)
);
printLivePass('API-HOLIDAY', 'configurable holiday rates and cross-midnight payroll through HTTP');
$updatedHoliday = $api->request('POST', '/holidays/multiplier', [
    'id' => $holiday['body']['data']['id'],
    'multiplier_basis_points' => 22500,
], $adminSession);
assertLiveApi(
    $updatedHoliday['http'] === 200
        && (int) $updatedHoliday['body']['data']['multiplier_basis_points'] === 22500,
    'API-RULES',
    'admin can update a holiday multiplier'
);
$fullHolidayUpdate = $api->request('POST', '/holidays/update', [
    'id' => $holiday['body']['data']['id'],
    'name' => 'Updated live holiday',
    'holiday_date' => '2026-12-26',
    'holiday_type' => 'special_non_working',
    'multiplier_basis_points' => 13000,
    'active' => false,
], $adminSession);
assertLiveApi(
    $fullHolidayUpdate['http'] === 200
        && $fullHolidayUpdate['body']['data']['holiday_date'] === '2026-12-26'
        && $fullHolidayUpdate['body']['data']['active'] === 0,
    'API-HOLIDAY',
    'holiday details can be edited and deactivated'
);
$deletedHoliday = $api->request('POST', '/holidays/delete', [
    'id' => $holiday['body']['data']['id'],
], $adminSession);
assertLiveApi($deletedHoliday['http'] === 200, 'API-HOLIDAY', 'holiday can be deleted');
$holidaysAfterDelete = $api->request('GET', '/holidays', null, $adminSession);
assertLiveApi(
    $holidaysAfterDelete['body']['data']['holidays'] === [],
    'API-HOLIDAY',
    'deleted holiday is removed from the calendar'
);

$payslip = $api->request(
    'GET',
    "/payslip?employee_id={$employeeId}&period_id={$periodId}",
    null,
    $adminSession
);
assertLiveApi($payslip['http'] === 200, 'API-PAYSLIP', 'saved payslip is returned');
assertLiveApi(count($payslip['body']['data']['payslip']['deductions']) === 4, 'API-PAYSLIP', 'deductions are listed separately');
$batchPayslips = $api->request('GET', "/payslips?period_id={$periodId}", null, $adminSession);
assertLiveApi(
    $batchPayslips['http'] === 200
        && count($batchPayslips['body']['data']['payslips']) === 1,
    'API-PAYSLIP',
    'all-employee payslip route returns every saved record'
);
printLivePass('API-PAYSLIP', 'individual and all-employee payslips read saved payroll records');

$remittance = $api->request('GET', "/reports/remittance?period_id={$periodId}", null, $adminSession);
assertLiveApi($remittance['http'] === 200, 'API-REPORTS', 'remittance report route succeeds');
assertLiveApi(count($remittance['body']['data']['remittance']) === 4, 'API-REPORTS', 'remittance groups statutory deductions');
$attendanceReport = $api->request('GET', '/reports/attendance', null, $adminSession);
assertLiveApi(
    $attendanceReport['http'] === 200
        && count($attendanceReport['body']['data']['details']) === array_sum(array_map(
            static fn (array $item): int => (int) $item['record_count'],
            $attendanceReport['body']['data']['summary']
        )),
    'API-REPORTS',
    'attendance report returns detailed records alongside its summary'
);
$filteredAttendanceReport = $api->request(
    'GET',
    '/reports/attendance?start_date=2026-11-02&end_date=2026-11-02',
    null,
    $adminSession
);
$attendanceDetails = $filteredAttendanceReport['body']['data']['details'] ?? [];
assertLiveApi(
    $filteredAttendanceReport['http'] === 200
        && count($attendanceDetails) === 1
        && $attendanceDetails[0]['employee_number'] === 'LIVE-EMP-001'
        && $attendanceDetails[0]['status'] === 'Late'
        && (float) $attendanceDetails[0]['worked_hours'] === 7.5,
    'API-REPORTS',
    'attendance report details respect the selected date range'
);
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
assertLiveApi($approved['http'] === 200, 'API-LIFECYCLE', 'processed payroll can be approved');
$approvedReprocess = $api->request('POST', '/payroll/reprocess', ['period_id' => $periodId], $adminSession);
assertLiveApi($approvedReprocess['http'] === 422, 'API-LIFECYCLE', 'approved payroll cannot be reprocessed');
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
    'role' => 'hr',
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

$compensation = $api->request('POST', '/employees/compensation', [
    'employee_id' => $employeeId,
    'pay_type' => 'hourly',
    'base_rate' => '125.50',
    'allowance' => '300',
], $adminSession);
assertLiveApi($compensation['http'] === 200, 'API-COMPENSATION', 'admin can update employee pay details');
$employees = $api->request('GET', '/employees', null, $adminSession);
$updatedEmployee = $employees['body']['data']['employees'][0] ?? null;
assertLiveApi(
    is_array($updatedEmployee)
        && $updatedEmployee['pay_type'] === 'hourly'
        && (float) $updatedEmployee['base_rate_php'] === 125.5,
    'API-COMPENSATION',
    'updated pay type and base rate are saved'
);
printLivePass('API-COMPENSATION', 'authorized compensation changes are persisted');

$hrAccount = $api->request('POST', '/users', [
    'email' => 'live-hr@example.test',
    'password' => 'LiveHrPassword123!',
    'role' => 'hr',
], $adminSession);
assertLiveApi($hrAccount['http'] === 200, 'API-COMPENSATION', 'admin can create an HR account');
$hrLogin = $api->request('POST', '/login', [
    'email' => 'live-hr@example.test',
    'password' => 'LiveHrPassword123!',
]);
assertLiveApi($hrLogin['http'] === 200, 'API-COMPENSATION', 'HR account can sign in');
$hrCompensation = $api->request('POST', '/employees/compensation', [
    'employee_id' => $employeeId,
    'pay_type' => 'hourly',
    'base_rate' => '130.55',
    'allowance' => '300',
], $hrLogin['cookie']);
assertLiveApi($hrCompensation['http'] === 200, 'API-COMPENSATION', 'HR can update employee pay details');

$rules = $api->request('GET', '/payroll/rules', null, $adminSession);
assertLiveApi($rules['http'] === 200, 'API-RULES', 'admin can retrieve payroll rules');
assertLiveApi(count($rules['body']['data']['tax_brackets']) === 6, 'API-RULES', 'annual tax brackets are available');
$settings = $rules['body']['data']['settings'];
$settings['night_shift_differential_basis_points'] = 1200;
$taxBrackets = $rules['body']['data']['tax_brackets'];
$taxBrackets[5]['marginal_rate_basis_points'] = 3400;
$invalidBrackets = $taxBrackets;
$invalidBrackets[0]['upper_bound_php'] = $invalidBrackets[1]['upper_bound_php'];
$invalidRules = $api->request('POST', '/payroll/rules', [
    'settings' => $settings,
    'tax_brackets' => $invalidBrackets,
], $adminSession);
assertLiveApi($invalidRules['http'] === 422, 'API-RULES', 'invalid tax bracket limits are rejected');
$savedRules = $api->request('POST', '/payroll/rules', [
    'settings' => $settings,
    'tax_brackets' => $taxBrackets,
], $adminSession);
assertLiveApi($savedRules['http'] === 200, 'API-RULES', 'admin can update payroll settings and tax bands');
$updatedRules = $api->request('GET', '/payroll/rules', null, $adminSession);
assertLiveApi(
    (int) $updatedRules['body']['data']['settings']['night_shift_differential_basis_points'] === 1200
        && (int) $updatedRules['body']['data']['tax_brackets'][5]['marginal_rate_basis_points'] === 3400,
    'API-RULES',
    'saved payroll settings and deduction schedules are returned'
);
printLivePass('API-RULES', 'integer percentage rates, tax bands, and holidays are configurable');

$deductions = $api->request('GET', '/payroll/deductions', null, $adminSession);
assertLiveApi($deductions['http'] === 200, 'API-DEDUCTIONS', 'admin can list percentage schedules');
$newDeduction = $api->request('POST', '/payroll/deductions', [
    'code' => 'UNION',
    'name' => 'Union contribution',
    'rate_basis_points' => 125,
    'monthly_cap_php' => 250.00,
    'active' => true,
], $adminSession);
assertLiveApi($newDeduction['http'] === 200, 'API-DEDUCTIONS', 'admin can create a basis-point schedule');
$deductionId = (int) $newDeduction['body']['data']['id'];
$updatedDeduction = $api->request('POST', '/payroll/deductions/update', [
    'id' => $deductionId,
    'code' => 'UNION',
    'name' => 'Union contribution',
    'rate_basis_points' => 150,
    'monthly_cap_php' => 300.00,
    'active' => true,
], $adminSession);
assertLiveApi($updatedDeduction['http'] === 200, 'API-DEDUCTIONS', 'admin can update a percentage schedule');
$deletedDeduction = $api->request(
    'POST',
    '/payroll/deductions/delete',
    ['id' => $deductionId],
    $adminSession
);
assertLiveApi($deletedDeduction['http'] === 200, 'API-DEDUCTIONS', 'admin can remove a deduction schedule');
printLivePass('API-DEDUCTIONS', 'percentage-based deduction schedules support full CRUD');

echo "All live API workflow cases passed.\n";
