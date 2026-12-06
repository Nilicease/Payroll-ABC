<?php

/**
 * Stores payroll percentages as integer basis points and converts deduction
 * schedules from fixed amounts to rates of monthly base salary.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE payroll_percentage_settings (
            setting_key TEXT PRIMARY KEY,
            basis_points INTEGER NOT NULL CHECK (basis_points >= 0),
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        INSERT INTO payroll_percentage_settings (setting_key, basis_points)
        SELECT 'overtime_multiplier', CAST(ROUND(setting_value * 10000) AS INTEGER)
        FROM payroll_settings WHERE setting_key = 'overtime_multiplier'
    ");
    $pdo->exec("
        INSERT INTO payroll_percentage_settings (setting_key, basis_points)
        SELECT 'night_shift_differential', CAST(ROUND(setting_value * 10000) AS INTEGER)
        FROM payroll_settings WHERE setting_key = 'night_shift_differential_rate'
    ");
    $pdo->exec("
        INSERT OR IGNORE INTO payroll_percentage_settings (setting_key, basis_points)
        VALUES ('overtime_multiplier', 12500), ('night_shift_differential', 1000)
    ");
    $pdo->exec("
        DELETE FROM payroll_settings
        WHERE setting_key IN ('overtime_multiplier', 'night_shift_differential_rate')
    ");

    $deductionColumns = array_column(
        $pdo->query('PRAGMA table_info(deductions)')->fetchAll(),
        'name'
    );
    if (!in_array('rate_basis_points', $deductionColumns, true)) {
        $pdo->exec("
            ALTER TABLE deductions
            ADD COLUMN rate_basis_points INTEGER NOT NULL DEFAULT 0
                CHECK (rate_basis_points >= 0 AND rate_basis_points <= 10000)
        ");
    }
    if (!in_array('monthly_cap_php', $deductionColumns, true)) {
        $pdo->exec("
            ALTER TABLE deductions
            ADD COLUMN monthly_cap_php REAL CHECK (monthly_cap_php IS NULL OR monthly_cap_php >= 0)
        ");
    }
    $pdo->exec("
        UPDATE deductions
        SET rate_basis_points = CASE code
                WHEN 'SSS' THEN 500
                WHEN 'PHILHEALTH' THEN 250
                WHEN 'PAGIBIG' THEN 200
                ELSE rate_basis_points
            END,
            monthly_cap_php = CASE code
                WHEN 'SSS' THEN 1750
                WHEN 'PHILHEALTH' THEN 2500
                WHEN 'PAGIBIG' THEN 200
                ELSE monthly_cap_php
            END
    ");

    $holidayColumns = array_column($pdo->query('PRAGMA table_info(holidays)')->fetchAll(), 'name');
    $holidayMultiplier = in_array('multiplier_basis_points', $holidayColumns, true)
        ? 'multiplier_basis_points'
        : 'CAST(ROUND(multiplier * 10000) AS INTEGER)';
    $pdo->exec("
        CREATE TABLE holidays_integer (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            holiday_date TEXT NOT NULL,
            holiday_type TEXT NOT NULL
                CHECK (holiday_type IN (
                    'regular',
                    'special_non_working',
                    'special_working',
                    'double_regular',
                    'double_special_non_working'
                )),
            multiplier_basis_points INTEGER NOT NULL
                CHECK (multiplier_basis_points >= 0 AND multiplier_basis_points <= 100000),
            active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(holiday_date)
        )
    ");
    $pdo->exec("
        INSERT INTO holidays_integer (
            id, name, holiday_date, holiday_type, multiplier_basis_points, active, created_at, updated_at
        )
        SELECT id, name, holiday_date, holiday_type, {$holidayMultiplier}, active, created_at, updated_at
        FROM holidays
    ");
    $pdo->exec('DROP TABLE holidays');
    $pdo->exec('ALTER TABLE holidays_integer RENAME TO holidays');

    $pdo->exec("
        CREATE TABLE payroll_tax_brackets_integer (
            sort_order INTEGER PRIMARY KEY CHECK (sort_order >= 0),
            upper_bound_php REAL,
            marginal_rate_basis_points INTEGER NOT NULL
                CHECK (marginal_rate_basis_points >= 0 AND marginal_rate_basis_points <= 10000)
        )
    ");
    $pdo->exec("
        INSERT INTO payroll_tax_brackets_integer (
            sort_order, upper_bound_php, marginal_rate_basis_points
        )
        SELECT sort_order, upper_bound_php,
               CAST(ROUND(marginal_rate * 10000) AS INTEGER)
        FROM payroll_tax_brackets
    ");
    $pdo->exec('DROP TABLE payroll_tax_brackets');
    $pdo->exec('ALTER TABLE payroll_tax_brackets_integer RENAME TO payroll_tax_brackets');
};
