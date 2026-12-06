<?php

declare(strict_types=1);

// Keep this lightweight bootstrap until the project adopts Composer autoloading.
require_once __DIR__ . '/Business/AttendanceCalculator.php';
require_once __DIR__ . '/Http/Request.php';
require_once __DIR__ . '/Http/ApiResponse.php';
require_once __DIR__ . '/Http/SessionManager.php';
require_once __DIR__ . '/Http/AccessControl.php';
require_once __DIR__ . '/Repositories/AttendanceRepository.php';
require_once __DIR__ . '/Repositories/AuditRepository.php';
require_once __DIR__ . '/Repositories/UserRepository.php';
require_once __DIR__ . '/Repositories/EmployeeRepository.php';
require_once __DIR__ . '/Repositories/PayrollRepository.php';
require_once __DIR__ . '/Repositories/PayrollPeriodRepository.php';
require_once __DIR__ . '/Repositories/ReportRepository.php';
require_once __DIR__ . '/Services/AttendanceService.php';
require_once __DIR__ . '/Services/AuthService.php';
require_once __DIR__ . '/Services/PayrollCalculationService.php';
require_once __DIR__ . '/Services/PayrollService.php';
require_once __DIR__ . '/Controllers/AuthController.php';
require_once __DIR__ . '/Controllers/ProfileController.php';
require_once __DIR__ . '/Controllers/UserController.php';
require_once __DIR__ . '/Controllers/EmployeeController.php';
require_once __DIR__ . '/Controllers/AttendanceController.php';
require_once __DIR__ . '/Controllers/AttendanceTypeController.php';
require_once __DIR__ . '/Controllers/PayrollController.php';
require_once __DIR__ . '/Controllers/PayrollPeriodController.php';
require_once __DIR__ . '/Controllers/PayslipController.php';
require_once __DIR__ . '/Controllers/ReportController.php';
require_once __DIR__ . '/Controllers/AuditController.php';
require_once __DIR__ . '/Repositories/HolidayRepository.php';
require_once __DIR__ . '/Controllers/HolidayController.php';
require_once __DIR__ . '/Repositories/OrganizationRepository.php';
require_once __DIR__ . '/Controllers/OrganizationController.php';
require_once __DIR__ . '/Repositories/PayrollRulesRepository.php';
require_once __DIR__ . '/Controllers/PayrollRulesController.php';

use Payroll\Controllers\AuditController;
use Payroll\Controllers\AuthController;
use Payroll\Business\AttendanceCalculator;
use Payroll\Controllers\AttendanceController;
use Payroll\Controllers\AttendanceTypeController;
use Payroll\Controllers\EmployeeController;
use Payroll\Controllers\HolidayController;
use Payroll\Controllers\OrganizationController;
use Payroll\Controllers\PayrollRulesController;
use Payroll\Controllers\ProfileController;
use Payroll\Controllers\PayslipController;
use Payroll\Controllers\PayrollController;
use Payroll\Controllers\PayrollPeriodController;
use Payroll\Controllers\ReportController;
use Payroll\Controllers\UserController;
use Payroll\Http\AccessControl;
use Payroll\Http\SessionManager;
use Payroll\Repositories\AttendanceRepository;
use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\EmployeeRepository;
use Payroll\Repositories\PayrollRepository;
use Payroll\Repositories\PayrollPeriodRepository;
use Payroll\Repositories\ReportRepository;
use Payroll\Repositories\HolidayRepository;
use Payroll\Repositories\OrganizationRepository;
use Payroll\Repositories\PayrollRulesRepository;
use Payroll\Repositories\UserRepository;
use Payroll\Services\AuthService;
use Payroll\Services\PayrollCalculationService;
use Payroll\Services\AttendanceService;
use Payroll\Services\PayrollService;

$sessionManager = new SessionManager();
$accessControl = new AccessControl($sessionManager);
$userRepository = new UserRepository($pdo);
$employeeRepository = new EmployeeRepository($pdo);
$attendanceRepository = new AttendanceRepository($pdo);
$auditRepository = new AuditRepository($pdo);
$payrollPeriodRepository = new PayrollPeriodRepository($pdo);
$reportRepository = new ReportRepository($pdo);
$holidayRepository = new HolidayRepository($pdo);
$organizationRepository = new OrganizationRepository($pdo);
$payrollRulesRepository = new PayrollRulesRepository($pdo);

$authController = new AuthController(
    new AuthService($userRepository, $sessionManager, $auditRepository),
    $sessionManager
);
$profileController = new ProfileController($userRepository, $accessControl, $auditRepository);
$userController = new UserController($userRepository, $accessControl, $auditRepository);
$employeeController = new EmployeeController($employeeRepository, $accessControl, $auditRepository);
$attendanceService = new AttendanceService(new AttendanceCalculator(), $attendanceRepository);
$attendanceController = new AttendanceController($attendanceService, $accessControl, $auditRepository);
$attendanceTypeController = new AttendanceTypeController($attendanceService, $accessControl, $auditRepository);
$payrollCalculator = new PayrollCalculationService();
$payrollRepository = new PayrollRepository($pdo);
$payrollService = new PayrollService($payrollCalculator, $payrollRepository, $auditRepository);
$payrollController = new PayrollController($payrollService, $accessControl);
$payrollPeriodController = new PayrollPeriodController(
    $payrollPeriodRepository,
    $accessControl,
    $auditRepository,
    $userRepository
);
$payslipController = new PayslipController($payrollPeriodRepository, $userRepository, $accessControl);
$reportController = new ReportController($reportRepository, $accessControl);
$auditController = new AuditController($auditRepository, $accessControl);
$holidayController = new HolidayController($holidayRepository, $accessControl, $auditRepository);
$organizationController = new OrganizationController($organizationRepository, $accessControl, $auditRepository);
$payrollRulesController = new PayrollRulesController($payrollRulesRepository, $accessControl, $auditRepository);
