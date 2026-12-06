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
        return $this->run($periodId, $actorId, false);
    }

    public function reprocess(int $periodId, int $actorId): int
    {
        return $this->run($periodId, $actorId, true);
    }

    private function run(int $periodId, int $actorId, bool $reprocess): int
    {
        $period = $this->repository->findPeriod($periodId);
        if ($period === null) {
            throw new RuntimeException('Payroll period not found.', 404);
        }
        if ($period['status'] === 'Released') {
            throw new RuntimeException('Released payroll periods are locked.', 409);
        }
        if ($period['status'] === 'Approved') {
            throw new RuntimeException('Approved payroll periods cannot be reprocessed.', 409);
        }
        $wasProcessed = $period['status'] === 'Processed' || $period['processed_at'] !== null;
        if ($reprocess && !$wasProcessed) {
            throw new RuntimeException('Payroll must be processed before it can be reprocessed.', 409);
        }
        if (!$reprocess && $wasProcessed) {
            throw new RuntimeException('Payroll period has already been processed. Use reprocess instead.', 409);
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
                $attendance = $this->addMissingWeekdayAbsences(
                    $attendance,
                    $employee,
                    $period,
                    $holidays
                );
                $calculation = $this->calculator->calculate(
                    $employee,
                    $attendance,
                    $holidays,
                    $schedules,
                    $rates,
                    $period,
                    $this->repository->taxBrackets()
                );
                $this->repository->saveRecord($periodId, (int) $employee['id'], $calculation);
            }
            if (!$this->repository->markProcessed($periodId)) {
                throw new RuntimeException('Payroll period could not be marked as processed.', 409);
            }
            $this->repository->commit();
        } catch (Throwable $exception) {
            $this->repository->rollBack();
            throw $exception;
        }

        $this->audit->record($actorId, $reprocess ? 'reprocess' : 'process', 'payroll_period', $periodId, [
            'employee_count' => count($employees),
        ]);

        return count($employees);
    }

    private function addMissingWeekdayAbsences(
        array $attendance,
        array $employee,
        array $period,
        array $holidays
    ): array {
        $startDate = (string) $period['start_date'];
        $endDate = (string) $period['end_date'];
        $recordedDates = [];
        foreach ($attendance as $record) {
            $date = (string) ($record['attendance_date'] ?? '');
            if ($date >= $startDate && $date <= $endDate) {
                $recordedDates[$date] = true;
            }

            $startedAt = trim((string) ($record['started_at'] ?? ''));
            $endedAt = trim((string) ($record['ended_at'] ?? ''));
            if ($startedAt === '' || $endedAt === '') {
                continue;
            }
            $start = new \DateTimeImmutable($startedAt);
            $end = new \DateTimeImmutable($endedAt);
            if ($end <= $start) {
                continue;
            }
            $lastCoveredDate = $end->modify('-1 second')->setTime(0, 0);
            for (
                $coveredDate = $start->setTime(0, 0);
                $coveredDate <= $lastCoveredDate;
                $coveredDate = $coveredDate->modify('+1 day')
            ) {
                $covered = $coveredDate->format('Y-m-d');
                if ($covered >= $startDate && $covered <= $endDate) {
                    $recordedDates[$covered] = true;
                }
            }
        }

        $holidayDates = [];
        foreach ($holidays as $holiday) {
            $date = (string) ($holiday['holiday_date'] ?? '');
            if ($date >= $startDate && $date <= $endDate) {
                $holidayDates[$date] = true;
            }
        }

        $firstDate = new \DateTimeImmutable($startDate);
        $hireDate = trim((string) ($employee['hire_date'] ?? ''));
        if ($hireDate !== '' && $hireDate > $startDate) {
            $firstDate = new \DateTimeImmutable($hireDate);
        }
        $lastDate = new \DateTimeImmutable($endDate);

        for ($date = $firstDate; $date <= $lastDate; $date = $date->modify('+1 day')) {
            $dateString = $date->format('Y-m-d');
            if (
                (int) $date->format('N') > 5
                || isset($recordedDates[$dateString])
                || isset($holidayDates[$dateString])
            ) {
                continue;
            }

            $attendance[] = [
                'attendance_date' => $dateString,
                'status' => 'Absent',
                'work_type_pays_when_unworked' => 0,
                'is_rest_day' => 0,
                'worked_hours' => 0,
                'overtime_hours' => 0,
            ];
        }

        return $attendance;
    }

    public function register(int $periodId): array
    {
        return $this->repository->register($periodId);
    }
}
