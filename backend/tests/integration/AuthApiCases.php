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
        $employeeIds = $this->createEmployeeAccountAndFixtures($pdo, $adminCookie);
        $employeeCookie = $this->employeeRoleChecks($employeeIds);
        $this->logoutAndCheckAnonymousAccess($adminCookie, $employeeCookie);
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

        $account = $this->api->request('POST', '/users', [
            'email' => 'employee@example.test',
            'password' => 'EmployeePass123!',
            'role' => 'employee',
        ], $adminCookie);
        $this->assert($account['body']['status'] === 'success', 'AU-05', 'admin creates employee account');

        $employee = $this->api->request('POST', '/employees', [
            'employee_number' => 'AUTH-EMP-001',
            'first_name' => 'Role',
            'last_name' => 'Test',
            'hire_date' => '2026-01-01',
            'pay_type' => 'monthly',
            'base_rate' => '10000',
        ], $adminCookie);
        $this->assert($employee['body']['status'] === 'success', 'AU-05', 'admin creates employee record');
        $employeeId = (int) $employee['body']['data']['id'];

        $link = $pdo->prepare("UPDATE users SET employee_id = ? WHERE id = ?");
        $link->execute([$employeeId, (int) $account['body']['data']['id']]);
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

        return [$employeeId, $periodId, $otherEmployeeId];
    }

    private function employeeRoleChecks(array $ids): string
    {
        [$employeeId, $periodId, $otherEmployeeId] = $ids;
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

        $directory = $this->api->request('GET', '/employees', null, $cookie);
        $this->assert($directory['http'] === 403, 'AU-05', 'employee cannot browse directory');

        $own = $this->api->request(
            'GET',
            "/payslip?employee_id={$employeeId}&period_id={$periodId}",
            null,
            $cookie
        );
        $this->assert($own['http'] === 200, 'AU-05', 'employee can view their payslip');

        $other = $this->api->request(
            'GET',
            "/payslip?employee_id={$otherEmployeeId}&period_id={$periodId}",
            null,
            $cookie
        );
        $this->assert($other['http'] === 403, 'AU-05', 'employee cannot view another payslip');
        $this->pass('AU-04', 'employee is denied administrator-only endpoints');
        $this->pass('AU-05', 'employee can view only their own payslip');
        return $cookie;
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
