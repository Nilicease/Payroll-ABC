<?php

declare(strict_types=1);

use Payroll\Http\Request;

// Keep this file as HTTP wiring only; endpoint behavior lives in controllers.
Route('POST', '/login', fn () => $GLOBALS['authController']->login(Request::jsonBody()));
Route('POST', '/logout', fn () => $GLOBALS['authController']->logout());
Route('GET', '/whoami', fn () => $GLOBALS['authController']->whoAmI());

Route('GET', '/users', fn () => $GLOBALS['userController']->list());
Route('POST', '/users', fn () => $GLOBALS['userController']->create(Request::jsonBody()));
Route('POST', '/users/status', fn () => $GLOBALS['userController']->setStatus(Request::jsonBody()));

Route('GET', '/employees', fn () => $GLOBALS['employeeController']->list(
    (string) Request::query('search', '')
));
Route('POST', '/employees', fn () => $GLOBALS['employeeController']->create(Request::jsonBody()));
Route('POST', '/employees/status', fn () => $GLOBALS['employeeController']->setStatus(Request::jsonBody()));

Route('POST', '/attendance', fn () => $GLOBALS['attendanceController']->record(Request::jsonBody()));
Route('GET', '/attendance', fn () => $GLOBALS['attendanceController']->list(
    Request::query('employee_id') === null ? null : (int) Request::query('employee_id')
));

Route('POST', '/payroll/periods', fn () => $GLOBALS['payrollPeriodController']->create(Request::jsonBody()));
Route('GET', '/payroll/periods', fn () => $GLOBALS['payrollPeriodController']->list());
Route('POST', '/payroll/process', fn () => $GLOBALS['payrollController']->process(
    (int) (Request::jsonBody()['period_id'] ?? 0)
));
Route('GET', '/payroll/register', fn () => $GLOBALS['payrollController']->register(
    (int) Request::query('period_id', 0)
));
Route('POST', '/payroll/approve', fn () => $GLOBALS['payrollPeriodController']->approve(Request::jsonBody()));
Route('POST', '/payroll/release', fn () => $GLOBALS['payrollPeriodController']->release(Request::jsonBody()));

Route('GET', '/payslip', fn () => $GLOBALS['payslipController']->show(
    (int) Request::query('employee_id', 0),
    (int) Request::query('period_id', 0)
));

Route('GET', '/reports/remittance', fn () => $GLOBALS['reportController']->remittance(
    (int) Request::query('period_id', 0)
));
Route('GET', '/reports/attendance', fn () => $GLOBALS['reportController']->attendance(
    Request::query('start_date') === null ? null : (string) Request::query('start_date'),
    Request::query('end_date') === null ? null : (string) Request::query('end_date')
));
Route('GET', '/reports/department-cost', fn () => $GLOBALS['reportController']->departmentCost(
    (int) Request::query('period_id', 0)
));
Route('GET', '/audit', fn () => $GLOBALS['auditController']->list());

Route('GET', '/holidays', fn () => $GLOBALS['holidayController']->list());
Route('POST', '/holidays', fn () => $GLOBALS['holidayController']->create(Request::jsonBody()));
