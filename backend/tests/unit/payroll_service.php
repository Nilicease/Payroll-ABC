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
            worked_hours REAL NOT NULL,
            overtime_hours REAL NOT NULL
        );
        CREATE TABLE payroll_periods (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            status TEXT NOT NULL
        );
        CREATE TABLE deductions (
            id INTEGER PRIMARY KEY,
            code TEXT NOT NULL,
            name TEXT NOT NULL,
            amount_php REAL NOT NULL,
            active INTEGER NOT NULL
        );
        CREATE TABLE holidays (
            id INTEGER PRIMARY KEY,
            holiday_date TEXT NOT NULL,
            holiday_type TEXT NOT NULL,
            multiplier REAL NOT NULL,
            active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE payroll_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value REAL NOT NULL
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

        INSERT INTO payroll_periods (id, name, start_date, end_date, status)
        VALUES (1, 'Test period', '2026-11-01', '2026-11-15', 'Pending');
        INSERT INTO payroll_settings (setting_key, setting_value) VALUES
            ('overtime_multiplier', 1.25),
            ('night_shift_differential_rate', 0.10),
            ('monthly_hours_divisor', 176.0),
            ('regular_hours_per_day', 8.0);
        INSERT INTO deductions (code, name, amount_php, active) VALUES
            ('SSS', 'SSS', 500, 1),
            ('PHILHEALTH', 'PhilHealth', 250, 1),
            ('PAGIBIG', 'Pag-IBIG', 200, 1),
            ('TAX', 'Withholding tax', 0, 1);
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

function addAttendance(PDO $pdo, int $employeeId, float $workedHours, float $overtimeHours): void
{
    $stmt = $pdo->prepare("
        INSERT INTO attendance_records (
            employee_id, attendance_date, worked_hours, overtime_hours
        ) VALUES (?, '2026-11-02', ?, ?)
    ");
    $stmt->execute([$employeeId, $workedHours, $overtimeHours]);
}

function runCase(string $caseId, callable $test): void
{
    $test();
    echo "{$caseId}: PASS\n";
}

runCase('PAY-01', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-01', 'monthly', 10000);

    assertSameValue(1, $service->process(1, 7), 'PAY-01 processed employee count');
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
    addEmployee($pdo, 'EMP-03', 'monthly', 10000, 500);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(500.0, (float) $record['allowance_php'], 'PAY-03 allowance');
    assertSameValue(10500.0, (float) $record['gross_pay_php'], 'PAY-03 gross pay');
});

runCase('PAY-04', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-04', 'monthly', 10000);

    $service->process(1, 7);
    $rows = $pdo->query("
        SELECT code, amount_php FROM payroll_deductions ORDER BY code
    ")->fetchAll();
    assertSameValue(4, count($rows), 'PAY-04 deduction line count');
    assertSameValue(950.0, array_sum(array_column($rows, 'amount_php')), 'PAY-04 deduction total');
});

runCase('PAY-05', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-05', 'monthly', 10000, 500);

    $service->process(1, 7);
    $record = $pdo->query("SELECT * FROM payroll_records")->fetch();
    assertSameValue(10500.0, (float) $record['gross_pay_php'], 'PAY-05 gross pay');
    assertSameValue(950.0, (float) $record['total_deductions_php'], 'PAY-05 deductions');
    assertSameValue(9550.0, (float) $record['net_pay_php'], 'PAY-05 net pay');
});

runCase('PAY-06', function (): void {
    [$pdo, $service] = payrollFixture();
    addEmployee($pdo, 'EMP-06A', 'monthly', 10000);
    addEmployee($pdo, 'EMP-06B', 'monthly', 12000);
    addEmployee($pdo, 'EMP-06X', 'monthly', 9000);
    $pdo->exec("UPDATE employees SET employment_status = 'inactive' WHERE employee_number = 'EMP-06X'");

    assertSameValue(2, $service->process(1, 7), 'PAY-06 processed count');
    assertSameValue(2, (int) $pdo->query("SELECT COUNT(*) FROM payroll_records")->fetchColumn(), 'PAY-06 record count');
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

echo "All payroll service cases passed.\n";
