<?php

declare(strict_types=1);

/**
 * Authentication and role behavior exercised through HTTP requests.
 */
final class AuthApiCases
{
    public function __construct(private LiveApiEnvironment $api)
    {
    }

    public function run(): void
    {
        $pdo = $this->api->database();
        $inactive = $pdo->prepare("
            INSERT INTO users (email, password, role, status)
            VALUES (?, ?, 'employee', 'inactive')
        ");
        $inactive->execute([
            'inactive@example.test',
            password_hash('InactivePass123!', PASSWORD_DEFAULT),
        ]);

        $adminCookie = $this->validAdminLogin();
        $this->rejectInvalidCredentials();
        $this->organizationCatalogs($adminCookie);
        $this->preventSelfDeactivation($adminCookie);
        $employeeIds = $this->createEmployeeAccountAndFixtures($pdo, $adminCookie);
        $this->rolePermissionChecks($employeeIds, $adminCookie);
        $employeeCookie = $this->employeeRoleChecks($employeeIds);
        $adminCookie = $this->changePassword($adminCookie);
        $this->logoutAndCheckAnonymousAccess($adminCookie, $employeeCookie);
    }

    private function organizationCatalogs(string $adminCookie): void
    {
        $department = $this->api->request('POST', '/departments', [
            'department_name' => 'Quality Assurance',
            'descriptions' => 'Test department',
        ], $adminCookie);
        $this->assert($department['http'] === 200, 'AU-ORG', 'admin can create a department');
        $departmentId = (int) $department['body']['data']['id'];

        $position = $this->api->request('POST', '/positions', [
            'position_name' => 'Payroll Analyst',
            'department_id' => $departmentId,
        ], $adminCookie);
        $this->assert($position['http'] === 200, 'AU-ORG', 'admin can create a department position');

        $positions = $this->api->request('GET', '/positions', null, $adminCookie);
        $this->assert(
            ($positions['body']['data']['positions'][0]['department_id'] ?? null) === $departmentId,
            'AU-ORG',
            'position list includes its department'
        );

        $duplicate = $this->api->request('POST', '/departments', [
            'department_name' => 'quality assurance',
        ], $adminCookie);
        $this->assert($duplicate['http'] === 422, 'AU-ORG', 'duplicate department names are rejected');
        $this->pass('AU-ORG', 'department and position catalogs are role protected and validated');
    }

    private function preventSelfDeactivation(string $adminCookie): void
    {
        $identity = $this->api->request('GET', '/whoami', null, $adminCookie);
        $response = $this->api->request('POST', '/users/status', [
            'user_id' => $identity['body']['data']['id'],
            'status' => 'inactive',
        ], $adminCookie);
        $this->assert($response['http'] === 403, 'AU-SELF', 'administrator cannot deactivate own account');
        $this->pass('AU-SELF', 'administrator self-deactivation is prevented');
    }

    private function changePassword(string $adminCookie): string
    {
        $wrongCurrent = $this->api->request('POST', '/change-password', [
            'current_password' => 'wrong-password',
            'new_password' => 'NewAdminPass123!',
            'new_password_confirmation' => 'NewAdminPass123!',
        ], $adminCookie);
        $this->assert($wrongCurrent['http'] === 422, 'AU-PASSWORD', 'incorrect current password is rejected');

        $changed = $this->api->request('POST', '/change-password', [
            'current_password' => 'admin1234',
            'new_password' => 'NewAdminPass123!',
            'new_password_confirmation' => 'NewAdminPass123!',
        ], $adminCookie);
        $this->assert($changed['http'] === 200, 'AU-PASSWORD', 'password can be changed with current password');
        $this->assert($changed['cookie'] !== $adminCookie, 'AU-PASSWORD', 'password change refreshes the session');

        $oldSession = $this->api->request('GET', '/whoami', null, $adminCookie);
        $this->assert($oldSession['http'] === 401, 'AU-PASSWORD', 'old session identifier is invalidated');
        $oldPasswordLogin = $this->api->request('POST', '/login', [
            'email' => 'root@admin.com',
            'password' => 'admin1234',
        ]);
        $this->assert($oldPasswordLogin['http'] === 401, 'AU-PASSWORD', 'old password cannot sign in');

        $newPasswordLogin = $this->api->request('POST', '/login', [
            'email' => 'root@admin.com',
            'password' => 'NewAdminPass123!',
        ]);
        $this->assert($newPasswordLogin['http'] === 200, 'AU-PASSWORD', 'new password can sign in');
        $this->pass('AU-PASSWORD', 'password updates are verified, hashed, and rotate the session');
        return $changed['cookie'];
    }

    private function validAdminLogin(): string
    {
        $login = $this->api->request('POST', '/login', [
            'email' => 'root@admin.com',
            'password' => 'admin1234',
        ]);
        $this->assert($login['http'] === 200, 'AU-01', 'valid credentials return 200');
        $this->assert($login['body']['status'] === 'success', 'AU-01', 'active account is authenticated');
        $this->assert($login['body']['data']['role'] === 'admin', 'AU-01', 'admin role is returned');
        $this->assert(is_string($login['cookie']), 'AU-01', 'login creates a session cookie');
        $this->pass('AU-01', 'active admin login establishes a session');
        return $login['cookie'];
    }

    private function rejectInvalidCredentials(): void
    {
        $wrongPassword = $this->api->request('POST', '/login', [
            'email' => 'root@admin.com',
            'password' => 'wrong-password',
        ]);
        $this->assert($wrongPassword['http'] === 401, 'AU-02', 'wrong password returns 401');

        $inactive = $this->api->request('POST', '/login', [
            'email' => 'inactive@example.test',
            'password' => 'InactivePass123!',
        ]);
        $this->assert($inactive['http'] === 401, 'AU-02', 'inactive user returns 401');
        $this->assert($inactive['body']['status'] === 'not-authenticated', 'AU-02', 'inactive user is rejected');
        $this->pass('AU-02', 'wrong password and inactive accounts are rejected');
    }

    private function createEmployeeAccountAndFixtures(PDO $pdo, string $adminCookie): array
    {
        $users = $this->api->request('GET', '/users', null, $adminCookie);
        $this->assert($users['http'] === 200, 'AU-05', 'admin can manage user accounts');

        $employee = $this->api->request('POST', '/employees', [
            'employee_number' => 'AUTH-EMP-001',
            'first_name' => 'Role',
            'last_name' => 'Test',
            'email' => 'employee@example.test',
            'hire_date' => '2026-01-01',
            'pay_type' => 'monthly',
            'base_rate' => '10000',
        ], $adminCookie);
        $this->assert($employee['body']['status'] === 'success', 'AU-05', 'admin creates employee record');
        $employeeId = (int) $employee['body']['data']['id'];

        $missingEmployeeNumber = $this->api->request('POST', '/users', [
            'employee_id' => $employeeId,
            'password' => 'EmployeePass123!',
            'role' => 'employee',
        ], $adminCookie);
        $this->assert(
            $missingEmployeeNumber['http'] === 422,
            'AU-LINK',
            'employee account creation requires an EMP number'
        );

        $account = $this->api->request('POST', '/users', [
            'employee_number' => 'AUTH-EMP-001',
            'password' => 'EmployeePass123!',
            'role' => 'employee',
        ], $adminCookie);
        $this->assert($account['body']['status'] === 'success', 'AU-05', 'admin creates employee account');

        $period = $pdo->prepare("
            INSERT INTO payroll_periods (name, period_type, start_date, end_date)
            VALUES ('Auth test', 'monthly', '2026-11-01', '2026-11-30')
        ");
        $period->execute();
        $periodId = (int) $pdo->lastInsertId();

        $other = $pdo->prepare("
            INSERT INTO employees (employee_number, first_name, last_name, hire_date)
            VALUES ('AUTH-EMP-002', 'Other', 'Employee', '2026-01-01')
        ");
        $other->execute();
        $otherEmployeeId = (int) $pdo->lastInsertId();

        $record = $pdo->prepare("
            INSERT INTO payroll_records (
                period_id, employee_id, basic_pay_php, gross_pay_php,
                total_deductions_php, net_pay_php
            ) VALUES (?, ?, 10000, 10000, 0, 10000)
        ");
        $record->execute([$periodId, $employeeId]);
        $record->execute([$periodId, $otherEmployeeId]);

        $otherPeriod = $pdo->prepare("
            INSERT INTO payroll_periods (name, period_type, start_date, end_date)
            VALUES ('Other employee only', 'monthly', '2026-10-01', '2026-10-31')
        ");
        $otherPeriod->execute();
        $otherPeriodId = (int) $pdo->lastInsertId();
        $record->execute([$otherPeriodId, $otherEmployeeId]);

        $orphanPassword = 'UnlinkedEmployee123!';
        $orphanAccount = $pdo->prepare("
            INSERT INTO users (email, password, role)
            VALUES (?, ?, 'employee')
        ");
        $orphanAccount->execute([
            'unlinked-employee@example.test',
            password_hash($orphanPassword, PASSWORD_DEFAULT),
        ]);
        $orphanUserId = (int) $pdo->lastInsertId();
        $orphanLogin = $this->api->request('POST', '/login', [
            'email' => 'unlinked-employee@example.test',
            'password' => $orphanPassword,
        ]);
        $orphanCookie = $orphanLogin['cookie'];
        $unlinkedPeriods = $this->api->request('GET', '/payroll/periods', null, $orphanCookie);
        $this->assert(
            $unlinkedPeriods['http'] === 403
                && str_contains(
                    (string) ($unlinkedPeriods['body']['message'] ?? ''),
                    'No employee record is linked'
                ),
            'AU-LINK',
            'employee period access explains an unlinked account'
        );

        $unlinkedEmployees = $this->api->request('GET', '/users/unlinked-employees', null, $adminCookie);
        $this->assert(
            $unlinkedEmployees['http'] === 200
                && in_array(
                    'AUTH-EMP-002',
                    array_column($unlinkedEmployees['body']['data']['employees'] ?? [], 'employee_number'),
                    true
                ),
            'AU-LINK',
            'admin can select unlinked employee records by employee number'
        );
        $linked = $this->api->request('POST', '/users/link-employee', [
            'user_id' => $orphanUserId,
            'employee_number' => 'AUTH-EMP-002',
        ], $adminCookie);
        $this->assert(
            $linked['http'] === 200
                && (int) ($linked['body']['data']['employee_id'] ?? 0) === $otherEmployeeId,
            'AU-LINK',
            'admin links an existing employee login through the employee foreign key'
        );
        $linkedPeriods = $this->api->request('GET', '/payroll/periods', null, $orphanCookie);
        $linkedPeriodIds = array_map(
            static fn (array $item): int => (int) $item['id'],
            $linkedPeriods['body']['data']['periods'] ?? []
        );
        $orphanPayslip = $this->api->request(
            'GET',
            "/payslip?period_id={$otherPeriodId}",
            null,
            $orphanCookie
        );
        $this->assert(
            $linkedPeriods['http'] === 200
                && in_array($periodId, $linkedPeriodIds, true)
                && in_array($otherPeriodId, $linkedPeriodIds, true)
                && $orphanPayslip['http'] === 200,
            'AU-LINK',
            'linked employee can load only periods and payslips tied to the selected employee number'
        );
        $this->pass('AU-LINK', 'employee account links use required employee numbers and the employee foreign key');

        return [$employeeId, $periodId, $otherEmployeeId, $otherPeriodId];
    }

    private function employeeRoleChecks(array $ids): string
    {
        [$employeeId, $periodId, $otherEmployeeId, $otherPeriodId] = $ids;
        $login = $this->api->request('POST', '/login', [
            'email' => 'employee@example.test',
            'password' => 'EmployeePass123!',
        ]);
        $this->assert($login['http'] === 200, 'AU-05', 'employee login succeeds');
        $cookie = $login['cookie'];
        $identity = $this->api->request('GET', '/whoami', null, $cookie);
        $this->assert($identity['body']['data']['role'] === 'employee', 'AU-05', 'role is stored in session');

        $adminOnly = $this->api->request('GET', '/users', null, $cookie);
        $this->assert($adminOnly['http'] === 403, 'AU-04', 'employee cannot list users');
        $this->assert($adminOnly['body']['status'] === 'not-permitted', 'AU-04', 'denial has consistent envelope');
        $employeeLink = $this->api->request('POST', '/users/link-employee', [
            'user_id' => $identity['body']['data']['id'],
            'employee_number' => 'AUTH-EMP-002',
        ], $cookie);
        $this->assert($employeeLink['http'] === 403, 'AU-05', 'employee cannot assign their own employee record');
        $selfPasswordChange = $this->api->request('POST', '/change-password', [
            'current_password' => 'EmployeePass123!',
            'new_password' => 'ChangedEmployeePass123!',
            'new_password_confirmation' => 'ChangedEmployeePass123!',
        ], $cookie);
        $this->assert($selfPasswordChange['http'] === 200, 'AU-05', 'employee may change their own password');
        $this->assert($selfPasswordChange['cookie'] !== $cookie, 'AU-05', 'employee password change refreshes the session');
        $cookie = $selfPasswordChange['cookie'];

        $directory = $this->api->request('GET', '/employees', null, $cookie);
        $this->assert($directory['http'] === 403, 'AU-05', 'employee cannot browse directory');
        $periods = $this->api->request('GET', '/payroll/periods', null, $cookie);
        $periodIds = array_map(
            static fn (array $period): int => (int) $period['id'],
            $periods['body']['data']['periods'] ?? []
        );
        $this->assert(
            $periods['http'] === 200
                && in_array($periodId, $periodIds, true)
                && !in_array($otherPeriodId, $periodIds, true),
            'AU-05',
            'employee period options include only periods with their own payslip'
        );
        $payChange = $this->api->request('POST', '/employees/compensation', [
            'employee_id' => $employeeId,
            'pay_type' => 'monthly',
            'base_rate' => 10000,
            'allowance' => 0,
        ], $cookie);
        $this->assert($payChange['http'] === 403, 'AU-05', 'employee cannot change pay details');
        $catalogCreate = $this->api->request('POST', '/departments', [
            'department_name' => 'Unauthorized department',
        ], $cookie);
        $this->assert($catalogCreate['http'] === 403, 'AU-05', 'employee cannot create a department');
        $payrollRules = $this->api->request('GET', '/payroll/rules', null, $cookie);
        $this->assert($payrollRules['http'] === 403, 'AU-05', 'employee cannot view or change payroll rules');
        $changePayrollRules = $this->api->request('POST', '/payroll/rules', [], $cookie);
        $this->assert($changePayrollRules['http'] === 403, 'AU-05', 'employee cannot update payroll rules');

        $own = $this->api->request(
            'GET',
            "/payslip?employee_id={$employeeId}&period_id={$periodId}",
            null,
            $cookie
        );
        $this->assert($own['http'] === 200, 'AU-05', 'employee can view their payslip');
        $selfService = $this->api->request(
            'GET',
            "/payslip?period_id={$periodId}",
            null,
            $cookie
        );
        $this->assert($selfService['http'] === 200, 'AU-05', 'employee payslip uses the linked employee record');

        $other = $this->api->request(
            'GET',
            "/payslip?employee_id={$otherEmployeeId}&period_id={$periodId}",
            null,
            $cookie
        );
        $this->assert($other['http'] === 403, 'AU-05', 'employee cannot view another payslip');
        $batch = $this->api->request('GET', "/payslips?period_id={$periodId}", null, $cookie);
        $this->assert($batch['http'] === 403, 'AU-05', 'employee cannot load batch payslips');
        $profileUpdate = $this->api->request('POST', '/profile', [
            'email' => 'changed@example.test',
        ], $cookie);
        $this->assert($profileUpdate['http'] === 403, 'AU-05', 'employee cannot change profile details');
        $this->pass('AU-04', 'employee is denied administrator-only endpoints');
        $this->pass('AU-05', 'employee can view only their own payslip');
        return $cookie;
    }

    private function rolePermissionChecks(array $ids, string $adminCookie): void
    {
        [$employeeId, $periodId] = $ids;
        $this->createStaffAccount('hr@example.test', 'hr', $adminCookie);
        $this->createStaffAccount('accountant@example.test', 'accountant', $adminCookie);
        $hrCookie = $this->login('hr@example.test', 'RoleTestPass123!');
        $accountantCookie = $this->login('accountant@example.test', 'RoleTestPass123!');

        $hrRules = $this->api->request('GET', '/payroll/rules', null, $hrCookie);
        $hrRegister = $this->api->request('GET', "/payroll/register?period_id={$periodId}", null, $hrCookie);
        $hrPayrollReport = $this->api->request(
            'GET',
            "/reports/remittance?period_id={$periodId}",
            null,
            $hrCookie
        );
        $hrPayslips = $this->api->request('GET', "/payslips?period_id={$periodId}", null, $hrCookie);
        $hrPeriodCreate = $this->api->request('POST', '/payroll/periods', [
            'name' => 'HR forbidden period',
            'period_type' => 'monthly',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], $hrCookie);
        $hrProcess = $this->api->request(
            'POST',
            '/payroll/process',
            ['period_id' => $periodId],
            $hrCookie
        );
        $hrApprove = $this->api->request(
            'POST',
            '/payroll/approve',
            ['period_id' => $periodId],
            $hrCookie
        );
        $hrRelease = $this->api->request(
            'POST',
            '/payroll/release',
            ['period_id' => $periodId],
            $hrCookie
        );
        $hrDelete = $this->api->request(
            'POST',
            '/payroll/periods/delete',
            ['period_id' => $periodId],
            $hrCookie
        );
        $this->assert(
            $hrRules['http'] === 403
                && $hrRegister['http'] === 403
                && $hrPayrollReport['http'] === 403
                && $hrPayslips['http'] === 403
                && $hrPeriodCreate['http'] === 403
                && $hrProcess['http'] === 403
                && $hrApprove['http'] === 403
                && $hrRelease['http'] === 403
                && $hrDelete['http'] === 403,
            'AU-HR',
            'HR is denied payroll rules, register, financial reports, payslip generation, and period creation'
        );

        $hrEmployeeUpdate = $this->api->request('POST', '/employees/update', [
            'employee_id' => $employeeId,
            'employee_number' => 'AUTH-EMP-001',
            'first_name' => 'Role',
            'last_name' => 'Test',
            'email' => 'changed-employee@example.test',
            'phone' => '',
            'sex' => 'unspecified',
            'birthday' => '',
            'civil_status' => 'single',
            'hire_date' => '2026-01-01',
            'employment_status' => 'active',
            'pay_type' => 'monthly',
            'base_rate' => 10000,
            'allowance' => 0,
        ], $hrCookie);
        $this->assert($hrEmployeeUpdate['http'] === 403, 'AU-HR', 'HR cannot change an employee email');
        $hrEmployeeEdit = $this->api->request('POST', '/employees/update', [
            'employee_id' => $employeeId,
            'employee_number' => 'AUTH-EMP-001',
            'first_name' => 'Role',
            'last_name' => 'Test',
            'email' => 'employee@example.test',
            'phone' => '555-0101',
            'sex' => 'unspecified',
            'birthday' => '',
            'civil_status' => 'single',
            'hire_date' => '2026-01-01',
            'employment_status' => 'active',
            'pay_type' => 'monthly',
            'base_rate' => 10000,
            'allowance' => 0,
        ], $hrCookie);
        $this->assert($hrEmployeeEdit['http'] === 200, 'AU-HR', 'HR can edit employee details without changing email');
        $hrProfileUpdate = $this->api->request('POST', '/profile', [
            'email' => 'changed-hr@example.test',
        ], $hrCookie);
        $this->assert($hrProfileUpdate['http'] === 403, 'AU-HR', 'HR cannot change account details');
        $hrHoliday = $this->api->request('POST', '/holidays', [
            'name' => 'HR forbidden holiday',
            'holiday_date' => '2027-01-02',
            'holiday_type' => 'regular',
        ], $hrCookie);
        $this->assert($hrHoliday['http'] === 403, 'AU-HR', 'HR cannot add holidays');
        $holidayForHr = $this->api->request('POST', '/holidays', [
            'name' => 'Holiday managed by HR',
            'holiday_date' => '2027-01-02',
            'holiday_type' => 'regular',
        ], $adminCookie);
        $hrHolidayUpdate = $this->api->request('POST', '/holidays/update', [
            'id' => $holidayForHr['body']['data']['id'],
            'name' => 'Holiday updated by HR',
            'holiday_date' => '2027-01-02',
            'holiday_type' => 'regular',
            'multiplier_basis_points' => 20000,
            'active' => true,
        ], $hrCookie);
        $hrHolidayDelete = $this->api->request('POST', '/holidays/delete', [
            'id' => $holidayForHr['body']['data']['id'],
        ], $hrCookie);
        $this->assert(
            $holidayForHr['http'] === 200
                && $hrHolidayUpdate['http'] === 200
                && $hrHolidayDelete['http'] === 200,
            'AU-HR',
            'HR can edit and delete holidays but cannot add them'
        );
        $this->pass('AU-HR', 'HR restrictions are enforced by the API');

        $accountantEmployees = $this->api->request('GET', '/employees', null, $accountantCookie);
        $accountantDepartments = $this->api->request('GET', '/departments', null, $accountantCookie);
        $accountantPositions = $this->api->request('GET', '/positions', null, $accountantCookie);
        $accountantAttendance = $this->api->request('GET', '/attendance', null, $accountantCookie);
        $accountantTypes = $this->api->request('GET', '/attendance-types', null, $accountantCookie);
        $accountantEmployeeCreate = $this->api->request('POST', '/employees', [
            'employee_number' => 'ACCOUNTANT-CANNOT-ADD',
            'first_name' => 'Not',
            'last_name' => 'Allowed',
            'hire_date' => '2026-01-01',
            'pay_type' => 'monthly',
            'base_rate' => 10000,
        ], $accountantCookie);
        $accountantEmployeeUpdate = $this->api->request('POST', '/employees/update', [
            'employee_id' => $employeeId,
        ], $accountantCookie);
        $accountantEmployeeStatus = $this->api->request('POST', '/employees/status', [
            'employee_id' => $employeeId,
            'employment_status' => 'inactive',
        ], $accountantCookie);
        $accountantCompensation = $this->api->request('POST', '/employees/compensation', [
            'employee_id' => $employeeId,
            'pay_type' => 'monthly',
            'base_rate' => 10000,
            'allowance' => 0,
        ], $accountantCookie);
        $accountantAttendanceReport = $this->api->request(
            'GET',
            '/reports/attendance',
            null,
            $accountantCookie
        );
        $listedEmployee = $accountantEmployees['body']['data']['employees'][0] ?? [];
        $this->assert(
            $accountantEmployees['http'] === 200
                && !array_key_exists('base_rate_php', $listedEmployee)
                && $accountantDepartments['http'] === 403
                && $accountantPositions['http'] === 403
                && $accountantAttendance['http'] === 403
                && $accountantTypes['http'] === 403
                && $accountantEmployeeCreate['http'] === 403
                && $accountantEmployeeUpdate['http'] === 403
                && $accountantEmployeeStatus['http'] === 403
                && $accountantCompensation['http'] === 403
                && $accountantAttendanceReport['http'] === 200,
            'AU-ACCOUNTANT',
            'accountant can view employees and attendance reports, but not employee pay, organization, or attendance operations'
        );

        foreach ([
            ['GET', '/payroll/rules', null],
            ['GET', "/payroll/register?period_id={$periodId}", null],
            ['GET', "/reports/remittance?period_id={$periodId}", null],
            ['GET', "/reports/department-cost?period_id={$periodId}", null],
            ['GET', "/payslips?period_id={$periodId}", null],
            ['GET', "/payslip?employee_id={$employeeId}&period_id={$periodId}", null],
        ] as [$method, $path, $payload]) {
            $response = $this->api->request($method, $path, $payload, $accountantCookie);
            $this->assert($response['http'] === 200, 'AU-ACCOUNTANT', "{$path} is available to accountants");
        }

        $createdPeriod = $this->api->request('POST', '/payroll/periods', [
            'name' => 'Accountant lifecycle period',
            'period_type' => 'weekly',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-13',
        ], $accountantCookie);
        $periodId = (int) ($createdPeriod['body']['data']['id'] ?? 0);
        $processed = $this->api->request(
            'POST',
            '/payroll/process',
            ['period_id' => $periodId],
            $accountantCookie
        );
        $approved = $this->api->request(
            'POST',
            '/payroll/approve',
            ['period_id' => $periodId],
            $accountantCookie
        );
        $released = $this->api->request(
            'POST',
            '/payroll/release',
            ['period_id' => $periodId],
            $accountantCookie
        );
        $deleted = $this->api->request(
            'POST',
            '/payroll/periods/delete',
            ['period_id' => $periodId],
            $accountantCookie
        );
        $this->assert(
            $createdPeriod['http'] === 200
                && $processed['http'] === 200
                && $approved['http'] === 200
                && $released['http'] === 200
                && $deleted['http'] === 200,
            'AU-ACCOUNTANT',
            'accountant can create, process, approve, release, and delete payroll periods'
        );
        $holiday = $this->api->request('POST', '/holidays', [
            'name' => 'Accountant holiday',
            'holiday_date' => '2027-01-03',
            'holiday_type' => 'regular',
        ], $accountantCookie);
        $this->assert($holiday['http'] === 200, 'AU-ACCOUNTANT', 'accountant can add holidays');
        $this->pass('AU-ACCOUNTANT', 'accountant permissions and exclusions are enforced by the API');
    }

    private function createStaffAccount(string $email, string $role, string $adminCookie): void
    {
        $response = $this->api->request('POST', '/users', [
            'email' => $email,
            'password' => 'RoleTestPass123!',
            'role' => $role,
        ], $adminCookie);
        $this->assert($response['http'] === 200, 'AU-ROLES', "admin can create {$role} test account");
    }

    private function login(string $email, string $password): string
    {
        $response = $this->api->request('POST', '/login', [
            'email' => $email,
            'password' => $password,
        ]);
        $this->assert($response['http'] === 200, 'AU-ROLES', "{$email} can sign in");
        return $response['cookie'];
    }

    private function logoutAndCheckAnonymousAccess(string $adminCookie, string $employeeCookie): void
    {
        $logout = $this->api->request('POST', '/logout', [], $adminCookie);
        $this->assert($logout['body']['status'] === 'success', 'AU-03', 'logout succeeds');
        $afterLogout = $this->api->request('GET', '/users', null, $adminCookie);
        $this->assert($afterLogout['http'] === 401, 'AU-03', 'logged-out session is rejected');
        $this->pass('AU-03', 'logout invalidates the session');

        $anonymous = $this->api->request('GET', '/employees');
        $this->assert($anonymous['http'] === 401, 'AU-04', 'anonymous access returns 401');
        $this->pass('AU-04', 'anonymous access to protected route is rejected');

        $employeeLogout = $this->api->request('POST', '/logout', [], $employeeCookie);
        $this->assert($employeeLogout['body']['status'] === 'success', 'AU-03', 'employee logout succeeds');
    }

    private function assert(bool $condition, string $case, string $reason): void
    {
        if (!$condition) {
            throw new RuntimeException("{$case} failed: {$reason}");
        }
    }

    private function pass(string $case, string $description): void
    {
        echo "{$case}: PASS — {$description}\n";
    }
}
