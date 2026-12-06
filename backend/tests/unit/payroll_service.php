<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/Services/PayrollCalculationService.php';
require_once __DIR__ . '/../../app/Repositories/AuditRepository.php';
require_once __DIR__ . '/../../app/Repositories/PayrollRepository.php';
require_once __DIR__ . '/../../app/Services/PayrollService.php';

use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\PayrollRepository;
use Payroll\Services\PayrollCalculationService;
use Payroll\Services\PayrollService;

function assertSameValue(mixed $expected, mixed $actual, string $testName): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            "{$testName} failed: expected " . var_export($expected, true)
            . ', got ' . var_export($actual, true)
        );
    }
}

function payrollFixture(): array
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("
        CREATE TABLE employees (
            id INTEGER PRIMARY KEY,
            employee_number TEXT NOT NULL,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL,
            hire_date TEXT NOT NULL DEFAULT '2020-01-01',
            employment_status TEXT NOT NULL,
            pay_type TEXT NOT NULL,
            base_rate_php REAL NOT NULL,
            allowance_php REAL NOT NULL
        );
        CREATE TABLE attendance_records (
            id INTEGER PRIMARY KEY,
            employee_id INTEGER NOT NULL,
            attendance_date TEXT NOT NULL,
            started_at TEXT,
            ended_at TEXT,
            break_started_at TEXT,
            break_ended_at TEXT,
            unpaid_break_minutes INTEGER NOT NULL DEFAULT 0,
            is_rest_day INTEGER NOT NULL DEFAULT 0,
            attendance_type_id INTEGER,
            status TEXT,
            worked_hours REAL NOT NULL,
            overtime_hours REAL NOT NULL
        );
        CREATE TABLE attendance_types (
            id INTEGER PRIMARY KEY,
            pays_when_unworked INTEGER NOT NULL,
            is_rest_day INTEGER NOT NULL
        );
        CREATE TABLE payroll_periods (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            period_type TEXT NOT NULL DEFAULT 'monthly',
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            status TEXT NOT NULL,
            processed_at TEXT,
            updated_at TEXT
        );
        CREATE TABLE deductions (
            id INTEGER PRIMARY KEY,
            code TEXT NOT NULL,
            name TEXT NOT NULL,
            amount_php REAL NOT NULL,
            rate_basis_points INTEGER NOT NULL,
            monthly_cap_php REAL,
            active INTEGER NOT NULL
        );
        CREATE TABLE holidays (
            id INTEGER PRIMARY KEY,
            holiday_date TEXT NOT NULL,
            holiday_type TEXT NOT NULL,
            multiplier_basis_points INTEGER NOT NULL,
            active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE payroll_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value REAL NOT NULL
        );
        CREATE TABLE payroll_percentage_settings (
            setting_key TEXT PRIMARY KEY,
            basis_points INTEGER NOT NULL
        );
        CREATE TABLE payroll_tax_brackets (
            sort_order INTEGER PRIMARY KEY,
            upper_bound_php REAL,
            marginal_rate_basis_points INTEGER NOT NULL
        );
        CREATE TABLE payroll_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            period_id INTEGER NOT NULL,
            employee_id INTEGER NOT NULL,
            basic_pay_php REAL NOT NULL DEFAULT 0,
            overtime_pay_php REAL NOT NULL DEFAULT 0,
            allowance_php REAL NOT NULL DEFAULT 0,
            gross_pay_php REAL NOT NULL DEFAULT 0,
            total_deductions_php REAL NOT NULL DEFAULT 0,
            net_pay_php REAL NOT NULL DEFAULT 0,
            holiday_premium_php REAL NOT NULL DEFAULT 0,
            night_shift_differential_php REAL NOT NULL DEFAULT 0,
            rest_day_premium_php REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'Pending',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(period_id, employee_id)
        );
        CREATE TABLE payroll_deductions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            payroll_record_id INTEGER NOT NULL,
            code TEXT NOT NULL,
            name TEXT NOT NULL,
            amount_php REAL NOT NULL
        );
        CREATE TABLE audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            action TEXT NOT NULL,
            entity TEXT NOT NULL,
            entity_id INTEGER,
            details TEXT
        );

        INSERT INTO payroll_periods (id, name, period_type, start_date, end_date, status)
        VALUES (1, 'Test period', 'monthly', '2026-11-02', '2026-11-02', 'Pending');
        INSERT INTO payroll_settings (setting_key, setting_value) VALUES
            ('monthly_hours_divisor', 176.0),
            ('regular_hours_per_day', 8.0);
        INSERT INTO payroll_percentage_settings (setting_key, basis_points) VALUES
            ('overtime_multiplier', 12500),
            ('night_shift_differential', 1000);
        INSERT INTO deductions (
            code, name, amount_php, rate_basis_points, monthly_cap_php, active
        ) VALUES
            ('SSS', 'SSS', 0, 500, 1750, 1),
            ('PHILHEALTH', 'PhilHealth', 0, 250, 2500, 1),
            ('PAGIBIG', 'Pag-IBIG', 0, 200, 200, 1),
            ('TAX', 'Withholding tax', 0, 0, NULL, 1);
        INSERT INTO payroll_tax_brackets (sort_order, upper_bound_php, marginal_rate_basis_points) VALUES
            (0, 250000, 0),
            (1, 400000, 1500),
            (2, 800000, 2000),
            (3, 2000000, 2500),
            (4, 8000000, 3000),
            (5, NULL, 3500);
    ");

    $repository = new PayrollRepository($pdo);
    $audit = new AuditRepository($pdo);
    $service = new PayrollService(new PayrollCalculationService(), $repository, $audit);
    return [$pdo, $service];
}

function addEmployee(
    PDO $pdo,
    string $number,
    string $payType,
    float $baseRatePhp,
    float $allowancePhp = 0.0
): int {
    $stmt = $pdo->prepare("
        INSERT INTO employees (
            employee_number, first_name, last_name, employment_status,
            pay_type, base_rate_php, allowance_php
        ) VALUES (?, 'Test', 'Employee', 'active', ?, ?, ?)
    ");
    $stmt->execute([$number, $payType, $baseRatePhp, $allowancePhp]);
    return (int) $pdo->lastInsertId();
}

function addAttendance(
    PDO $pdo,
    int $employeeId,
    float $workedHours,
    float $overtimeHours,
    string $date = '2026-11-02'
): void
{
    $stmt = $pdo->prepare("
        INSERT INTO attendance_records (
            employee_id, attendance_date, worked_hours, overtime_hours
        ) VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$employeeId, $date, $workedHours, $overtimeHours]);
}

function runCase(string $caseId, callable $test): void
{
    $test();
    echo "{$caseId}: PASS\n";
}

runCase('PAY-01', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-01', 'monthly', 10000);
    addAttendance($pdo, $employeeId, 8, 0);

    assertSameValue(1, $service->process(1, 7), 'PAY-01 processed employee count');
    assertSameValue(
        1,
        (int) $pdo->query("SELECT processed_at IS NOT NULL FROM payroll_periods WHERE id = 1")->fetchColumn(),
        'PAY-01 records the payroll processing state'
    );
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(10000.0, (float) $record['basic_pay_php'], 'PAY-01 monthly basic salary in PHP');
});

runCase('PAY-02', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-02', 'hourly', 100);
    addAttendance($pdo, $employeeId, 10, 2);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(800.0, (float) $record['basic_pay_php'], 'PAY-02 basic pay');
    assertSameValue(250.0, (float) $record['overtime_pay_php'], 'PAY-02 overtime pay');
});

runCase('PAY-03', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-03', 'monthly', 10000, 500);
    addAttendance($pdo, $employeeId, 8, 0);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(500.0, (float) $record['allowance_php'], 'PAY-03 allowance');
    assertSameValue(10500.0, (float) $record['gross_pay_php'], 'PAY-03 gross pay');
});

runCase('PAY-04', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-04', 'monthly', 10000);
    addAttendance($pdo, $employeeId, 8, 0);

    $service->process(1, 7);
    $rows = $pdo->query("
        SELECT code, amount_php FROM payroll_deductions ORDER BY code
    ")->fetchAll();
    assertSameValue(4, count($rows), 'PAY-04 deduction line count');
    assertSameValue(950.0, array_sum(array_column($rows, 'amount_php')), 'PAY-04 deduction total');
});

runCase('PAY-05', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-05', 'monthly', 10000, 500);
    addAttendance($pdo, $employeeId, 8, 0);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(10500.0, (float) $record['gross_pay_php'], 'PAY-05 gross pay');
    assertSameValue(950.0, (float) $record['total_deductions_php'], 'PAY-05 deductions');
    assertSameValue(9550.0, (float) $record['net_pay_php'], 'PAY-05 net pay');
});

runCase('PAY-06', function (): void {
    [$pdo, $service] = payrollFixture();
    $firstEmployeeId = addEmployee($pdo, 'EMP-06A', 'monthly', 10000);
    $secondEmployeeId = addEmployee($pdo, 'EMP-06B', 'monthly', 12000);
    addAttendance($pdo, $firstEmployeeId, 8, 0);
    addAttendance($pdo, $secondEmployeeId, 8, 0);
    addEmployee($pdo, 'EMP-06X', 'monthly', 9000);
    $pdo->exec("UPDATE employees SET employment_status = 'inactive' WHERE employee_number = 'EMP-06X'");

    assertSameValue(2, $service->process(1, 7), 'PAY-06 processed count');
    assertSameValue(2, (int) $pdo->query("SELECT COUNT(*) FROM payroll_records")->fetchColumn(), 'PAY-06 record count');
});

runCase('PAY-ABSENCE', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-ABSENT', 'monthly', 10000);
    $pdo->exec("
        UPDATE payroll_periods
        SET start_date = '2026-11-02', end_date = '2026-11-05'
        WHERE id = 1
    ");
    addAttendance($pdo, $employeeId, 8, 0, '2026-11-02');
    $pdo->exec("
        INSERT INTO holidays (holiday_date, holiday_type, multiplier_basis_points)
        VALUES ('2026-11-04', 'regular', 20000)
    ");

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(
        9090.91,
        (float) $record['basic_pay_php'],
        'Missing weekdays are unpaid while holidays are excluded from absence deductions'
    );
});

runCase('PAY-ABSENCE-HIRE-DATE', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-HIRED-MIDPERIOD', 'monthly', 10000);
    $pdo->exec("
        UPDATE payroll_periods
        SET start_date = '2026-11-02', end_date = '2026-11-04'
        WHERE id = 1
    ");
    $stmt = $pdo->prepare("UPDATE employees SET hire_date = ? WHERE id = ?");
    $stmt->execute(['2026-11-04', $employeeId]);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(
        9545.45,
        (float) $record['basic_pay_php'],
        'Dates before the hire date are not counted as absences'
    );
});

runCase('PAY-ABSENCE-WEEKEND', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-WEEKEND', 'monthly', 10000);
    $pdo->exec("
        UPDATE payroll_periods
        SET start_date = '2026-11-07', end_date = '2026-11-08'
        WHERE id = 1
    ");

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(10000.0, (float) $record['basic_pay_php'], 'Weekend dates are not treated as missing workdays');
});

runCase('PAY-ABSENCE-OVERNIGHT', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-OVERNIGHT', 'monthly', 10000);
    $pdo->exec("
        UPDATE payroll_periods
        SET start_date = '2026-11-03', end_date = '2026-11-03'
        WHERE id = 1
    ");
    $stmt = $pdo->prepare("
        INSERT INTO attendance_records (
            employee_id, attendance_date, started_at, ended_at, worked_hours, overtime_hours
        ) VALUES (?, '2026-11-02', '2026-11-02 22:00:00', '2026-11-03 06:00:00', 8, 0)
    ");
    $stmt->execute([$employeeId]);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(
        10000.0,
        (float) $record['basic_pay_php'],
        'An overnight shift covering the date prevents a missing-day absence'
    );
});

runCase('PAY-REPROCESS', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-REPROCESS', 'monthly', 10000);
    addAttendance($pdo, $employeeId, 8, 0);
    $service->process(1, 7);
    $update = $pdo->prepare("UPDATE employees SET base_rate_php = ? WHERE id = ?");
    $update->execute([20000, $employeeId]);

    try {
        $service->process(1, 7);
        throw new RuntimeException('PAY-REPROCESS failed: a processed period was processed again without reprocess.');
    } catch (RuntimeException $exception) {
        assertSameValue(
            'Payroll period has already been processed. Use reprocess instead.',
            $exception->getMessage(),
            'PAY-REPROCESS requires the explicit reprocess action'
        );
    }

    assertSameValue(1, $service->reprocess(1, 7), 'PAY-REPROCESS employee count');
    assertSameValue(
        20000.0,
        (float) $pdo->query("SELECT basic_pay_php FROM payroll_records")->fetchColumn(),
        'PAY-REPROCESS refreshes the saved payroll calculation'
    );
    assertSameValue(
        'reprocess',
        (string) $pdo->query("SELECT action FROM audit_logs ORDER BY id DESC LIMIT 1")->fetchColumn(),
        'PAY-REPROCESS records a distinct audit action'
    );
});

runCase('PAY-07', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-07A', 'monthly', 10000);
    addEmployee($pdo, 'EMP-07B', 'invalid', 10000);

    try {
        $service->process(1, 7);
        throw new RuntimeException('PAY-07 failed: invalid pay type was accepted.');
    } catch (InvalidArgumentException $exception) {
        assertSameValue(
            'pay_type must be hourly, daily, or monthly.',
            $exception->getMessage(),
            'PAY-07 validation message'
        );
    }
    assertSameValue(0, (int) $pdo->query("SELECT COUNT(*) FROM payroll_records")->fetchColumn(), 'PAY-07 transaction rollback');
});

runCase('PAY-LOCK', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-LOCK', 'monthly', 10000);
    $pdo->exec("UPDATE payroll_periods SET status = 'Released' WHERE id = 1");

    try {
        $service->process(1, 7);
        throw new RuntimeException('PAY-LOCK failed: released period was recalculated.');
    } catch (RuntimeException $exception) {
        assertSameValue('Released payroll periods are locked.', $exception->getMessage(), 'PAY-LOCK message');
    }
});

runCase('PAY-FREQUENCY', function (): void {
    [$pdo, $service] = payrollFixture();
    $employeeId = addEmployee($pdo, 'EMP-SEMI', 'monthly', 30000);
    addAttendance($pdo, $employeeId, 8, 0);
    $pdo->exec("UPDATE payroll_periods SET period_type = 'semimonthly'");
    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(15000.0, (float) $record['basic_pay_php'], 'Semi-monthly base pay is half the monthly salary');
    assertSameValue(15000.0, (float) $record['gross_pay_php'], 'Semi-monthly gross pay');
    assertSameValue(1728.75, (float) $record['total_deductions_php'], 'Semi-monthly deductions and calculated tax');
    assertSameValue(1225.0, (float) $pdo->query("
        SELECT SUM(amount_php) FROM payroll_deductions WHERE code != 'TAX'
    ")->fetchColumn(), 'Semi-monthly statutory deductions');
    assertSameValue(503.75, (float) $pdo->query("
        SELECT amount_php FROM payroll_deductions WHERE code = 'TAX'
    ")->fetchColumn(), 'Semi-monthly tax withholding');

    [$weeklyPdo, $weeklyService] = payrollFixture();
    $weeklyEmployeeId = addEmployee($weeklyPdo, 'EMP-WEEK', 'monthly', 30000);
    addAttendance($weeklyPdo, $weeklyEmployeeId, 8, 0);
    $weeklyPdo->exec("UPDATE payroll_periods SET period_type = 'weekly'");
    $weeklyService->process(1, 7);
    $weeklyRecord = $weeklyPdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(6923.08, (float) $weeklyRecord['basic_pay_php'], 'Weekly base pay uses 52 annual pay periods');
    assertSameValue(565.38, (float) $weeklyPdo->query("
        SELECT SUM(amount_php) FROM payroll_deductions WHERE code != 'TAX'
    ")->fetchColumn(), 'Weekly statutory deductions are prorated');
    assertSameValue(232.5, (float) $weeklyPdo->query("
        SELECT amount_php FROM payroll_deductions WHERE code = 'TAX'
    ")->fetchColumn(), 'Weekly tax withholding is prorated from annual tax');
    assertSameValue(797.88, (float) $weeklyRecord['total_deductions_php'], 'Weekly total deductions include withholding tax');
});

echo "All payroll service cases passed.\n";
