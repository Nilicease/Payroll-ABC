<?php

declare(strict_types=1);

namespace Payroll\Services;

use Payroll\Repositories\AuditRepository;
use Payroll\Repositories\PayrollRepository;
use RuntimeException;
use Throwable;

/**
 * Coordinates payroll processing as one transaction and records its audit event.
 */
final class PayrollService
{
    public function __construct(
        private PayrollCalculationService $calculator,
        private PayrollRepository $repository,
        private AuditRepository $audit
    ) {
    }

    public function process(int $periodId, int $actorId): int
    {
        $period = $this->repository->findPeriod($periodId);
        if ($period === null) {
            throw new RuntimeException('Payroll period not found.', 404);
        }
        if ($period['status'] === 'Released') {
            throw new RuntimeException('Released payroll periods are locked.', 409);
        }

        $employees = $this->repository->activeEmployees();
        $schedules = $this->repository->activeDeductionSchedules();
        $holidays = $this->repository->holidays(
            (new \DateTimeImmutable($period['start_date']))->modify('-1 day')->format('Y-m-d'),
            (new \DateTimeImmutable($period['end_date']))->modify('+1 day')->format('Y-m-d')
        );
        $rates = $this->repository->payrollSettings();
        $this->repository->beginTransaction();
        try {
            foreach ($employees as $employee) {
                $attendance = $this->repository->attendanceForEmployee(
                    (int) $employee['id'],
                    $period['start_date'],
                    $period['end_date']
                );
                $calculation = $this->calculator->calculate(
                    $employee,
                    $attendance,
                    $holidays,
                    $schedules,
                    $rates
                );
                $this->repository->saveRecord($periodId, (int) $employee['id'], $calculation);
            }
            $this->repository->commit();
        } catch (Throwable $exception) {
            $this->repository->rollBack();
            throw $exception;
        }

        $this->audit->record($actorId, 'process', 'payroll_period', $periodId, [
            'employee_count' => count($employees),
        ]);

        return count($employees);
    }

    public function register(int $periodId): array
    {
        return $this->repository->register($periodId);
    }
}
