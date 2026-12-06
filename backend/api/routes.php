<?php

declare(strict_types=1);

use Payroll\Http\Request;

// Keep this file as HTTP wiring only; endpoint behavior lives in controllers.
Route('POST', '/login', fn () => $GLOBALS['authController']->login(Request::jsonBody()));
Route('POST', '/logout', fn () => $GLOBALS['authController']->logout());
Route('POST', '/change-password', fn () => $GLOBALS['authController']->changePassword(Request::jsonBody()));
Route('GET', '/whoami', fn () => $GLOBALS['authController']->whoAmI());
Route('GET', '/profile', fn () => $GLOBALS['profileController']->show());
Route('POST', '/profile', fn () => $GLOBALS['profileController']->update(Request::jsonBody()));

Route('GET', '/departments', fn () => $GLOBALS['organizationController']->departments());
Route('POST', '/departments', fn () => $GLOBALS['organizationController']->createDepartment(Request::jsonBody()));
Route('POST', '/departments/update', fn () => $GLOBALS['organizationController']->updateDepartment(Request::jsonBody()));
Route('GET', '/positions', fn () => $GLOBALS['organizationController']->positions());
Route('POST', '/positions', fn () => $GLOBALS['organizationController']->createPosition(Request::jsonBody()));
Route('POST', '/positions/update', fn () => $GLOBALS['organizationController']->updatePosition(Request::jsonBody()));

Route('GET', '/users', fn () => $GLOBALS['userController']->list());
Route('GET', '/users/available-employees', fn () => $GLOBALS['userController']->availableEmployees());
Route('GET', '/users/unlinked-employees', fn () => $GLOBALS['userController']->unlinkedEmployees());
Route('POST', '/users', fn () => $GLOBALS['userController']->create(Request::jsonBody()));
Route('POST', '/users/link-employee', fn () => $GLOBALS['userController']->linkEmployee(Request::jsonBody()));
Route('POST', '/users/status', fn () => $GLOBALS['userController']->setStatus(Request::jsonBody()));

Route('GET', '/employees', fn () => $GLOBALS['employeeController']->list(
    (string) Request::query('search', '')
));
Route('POST', '/employees', fn () => $GLOBALS['employeeController']->create(Request::jsonBody()));
Route('POST', '/employees/update', fn () => $GLOBALS['employeeController']->update(Request::jsonBody()));
Route('POST', '/employees/status', fn () => $GLOBALS['employeeController']->setStatus(Request::jsonBody()));
Route('POST', '/employees/compensation', fn () => $GLOBALS['employeeController']->updateCompensation(Request::jsonBody()));

Route('POST', '/attendance', fn () => $GLOBALS['attendanceController']->record(Request::jsonBody()));
Route('GET', '/attendance', fn () => $GLOBALS['attendanceController']->list(
    Request::query('employee_id') === null ? null : (int) Request::query('employee_id')
));
Route('GET', '/attendance-types', fn () => $GLOBALS['attendanceTypeController']->list());
Route('GET', '/attendance-types/manage', fn () => $GLOBALS['attendanceTypeController']->manageList());
Route('POST', '/attendance-types', fn () => $GLOBALS['attendanceTypeController']->create(Request::jsonBody()));
Route('POST', '/attendance-types/update', fn () => $GLOBALS['attendanceTypeController']->update(Request::jsonBody()));
Route('POST', '/attendance-types/delete', fn () => $GLOBALS['attendanceTypeController']->delete(Request::jsonBody()));

Route('POST', '/payroll/periods', fn () => $GLOBALS['payrollPeriodController']->create(Request::jsonBody()));
Route('GET', '/payroll/periods', fn () => $GLOBALS['payrollPeriodController']->list());
Route('POST', '/payroll/periods/delete', fn () => $GLOBALS['payrollPeriodController']->delete(Request::jsonBody()));
Route('POST', '/payroll/process', fn () => $GLOBALS['payrollController']->process(
    (int) (Request::jsonBody()['period_id'] ?? 0)
));
Route('POST', '/payroll/reprocess', fn () => $GLOBALS['payrollController']->reprocess(
    (int) (Request::jsonBody()['period_id'] ?? 0)
));
Route('GET', '/payroll/register', fn () => $GLOBALS['payrollController']->register(
    (int) Request::query('period_id', 0)
));
Route('POST', '/payroll/approve', fn () => $GLOBALS['payrollPeriodController']->approve(Request::jsonBody()));
Route('POST', '/payroll/release', fn () => $GLOBALS['payrollPeriodController']->release(Request::jsonBody()));

Route('GET', '/payslip', fn () => $GLOBALS['payslipController']->show(
    Request::query('employee_id') === null ? null : (int) Request::query('employee_id'),
    (int) Request::query('period_id', 0)
));
Route('GET', '/payslips', fn () => $GLOBALS['payslipController']->batch(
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
Route('POST', '/holidays/update', fn () => $GLOBALS['holidayController']->update(Request::jsonBody()));
Route('POST', '/holidays/delete', fn () => $GLOBALS['holidayController']->delete(Request::jsonBody()));
Route('POST', '/holidays/multiplier', fn () => $GLOBALS['holidayController']->updateMultiplier(Request::jsonBody()));

Route('GET', '/payroll/rules', fn () => $GLOBALS['payrollRulesController']->show());
Route('POST', '/payroll/rules', fn () => $GLOBALS['payrollRulesController']->update(Request::jsonBody()));
Route('GET', '/payroll/deductions', fn () => $GLOBALS['payrollRulesController']->listDeductions());
Route('POST', '/payroll/deductions', fn () => $GLOBALS['payrollRulesController']->createDeduction(Request::jsonBody()));
Route('POST', '/payroll/deductions/update', fn () => $GLOBALS['payrollRulesController']->updateDeduction(Request::jsonBody()));
Route('POST', '/payroll/deductions/delete', fn () => $GLOBALS['payrollRulesController']->deleteDeduction(Request::jsonBody()));
