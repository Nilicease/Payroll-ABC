<?php

declare(strict_types=1);

namespace Payroll\Repositories;

use PDO;
use PDOException;
use Throwable;

/**
 * Reads and updates the configurable payroll calculation rules.
 */
final class PayrollRulesRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function settings(): array
    {
        $settings = [];
        foreach ($this->pdo->query("
            SELECT setting_key, setting_value
            FROM payroll_settings
            ORDER BY setting_key
        ") as $row) {
            $settings[$row['setting_key']] = (float) $row['setting_value'];
        }
        foreach ($this->pdo->query("
            SELECT setting_key, basis_points
            FROM payroll_percentage_settings
            ORDER BY setting_key
        ") as $row) {
            $key = $row['setting_key'] === 'overtime_multiplier'
                ? 'overtime_multiplier_basis_points'
                : 'night_shift_differential_basis_points';
            $settings[$key] = (int) $row['basis_points'];
        }
        return $settings;
    }

    public function deductions(): array
    {
        return $this->pdo->query("
            SELECT id, code, name, rate_basis_points, monthly_cap_php, active
            FROM deductions
            WHERE code != 'TAX'
            ORDER BY id
        ")->fetchAll();
    }

    public function createDeduction(array $deduction): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO deductions (
                code, name, rate_basis_points, monthly_cap_php, active, amount_php
            ) VALUES (?, ?, ?, ?, ?, 0)
        ");
        $stmt->execute([
            $deduction['code'],
            $deduction['name'],
            $deduction['rate_basis_points'],
            $deduction['monthly_cap_php'],
            $deduction['active'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateDeduction(int $id, array $deduction): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE deductions
            SET code = ?, name = ?, rate_basis_points = ?, monthly_cap_php = ?,
                active = ?, amount_php = 0
            WHERE id = ? AND code != 'TAX'
        ");
        $stmt->execute([
            $deduction['code'],
            $deduction['name'],
            $deduction['rate_basis_points'],
            $deduction['monthly_cap_php'],
            $deduction['active'],
            $id,
        ]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        $exists = $this->pdo->prepare("SELECT 1 FROM deductions WHERE id = ? AND code != 'TAX'");
        $exists->execute([$id]);
        return $exists->fetchColumn() !== false;
    }

    public function deleteDeduction(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM deductions WHERE id = ? AND code != 'TAX'");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function taxBrackets(): array
    {
        return $this->pdo->query("
            SELECT upper_bound_php, marginal_rate_basis_points
            FROM payroll_tax_brackets
            ORDER BY sort_order
        ")->fetchAll();
    }

    public function save(array $settings, array $taxBrackets): void
    {
        $this->pdo->beginTransaction();
        try {
            $saveSetting = $this->pdo->prepare("
                INSERT INTO payroll_settings (setting_key, setting_value, updated_at)
                VALUES (?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(setting_key) DO UPDATE SET
                    setting_value = excluded.setting_value,
                    updated_at = CURRENT_TIMESTAMP
            ");
            $percentages = [
                'overtime_multiplier' => $settings['overtime_multiplier_basis_points'],
                'night_shift_differential' => $settings['night_shift_differential_basis_points'],
            ];
            unset(
                $settings['overtime_multiplier_basis_points'],
                $settings['night_shift_differential_basis_points']
            );
            foreach ($settings as $key => $value) {
                $saveSetting->execute([$key, $value]);
            }
            $savePercentage = $this->pdo->prepare("
                INSERT INTO payroll_percentage_settings (setting_key, basis_points, updated_at)
                VALUES (?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(setting_key) DO UPDATE SET
                    basis_points = excluded.basis_points,
                    updated_at = CURRENT_TIMESTAMP
            ");
            foreach ($percentages as $key => $value) {
                $savePercentage->execute([$key, $value]);
            }

            $this->pdo->exec("DELETE FROM payroll_tax_brackets");
            $saveBracket = $this->pdo->prepare("
                INSERT INTO payroll_tax_brackets (
                    sort_order, upper_bound_php, marginal_rate_basis_points
                )
                VALUES (?, ?, ?)
            ");
            foreach ($taxBrackets as $index => $bracket) {
                $saveBracket->execute([
                    $index,
                    $bracket['upper_bound_php'],
                    $bracket['marginal_rate_basis_points'],
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
