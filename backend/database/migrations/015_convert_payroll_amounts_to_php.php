<?php

/**
 * Converts payroll record amounts from centavos to PHP-denominated REAL values.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(payroll_records)')->fetchAll(), 'name');
    $amounts = [
        'basic_pay_centavos' => 'basic_pay_php',
        'overtime_pay_centavos' => 'overtime_pay_php',
        'allowance_centavos' => 'allowance_php',
        'gross_pay_centavos' => 'gross_pay_php',
        'total_deductions_centavos' => 'total_deductions_php',
        'net_pay_centavos' => 'net_pay_php',
    ];

    foreach ($amounts as $legacy => $current) {
        if (!in_array($current, $columns, true)) {
            $pdo->exec("ALTER TABLE payroll_records ADD COLUMN {$current} REAL NOT NULL DEFAULT 0");
            if (in_array($legacy, $columns, true)) {
                $pdo->exec("UPDATE payroll_records SET {$current} = {$legacy} / 100.0");
            }
        }
    }
    foreach (array_keys($amounts) as $legacy) {
        if (in_array($legacy, $columns, true)) {
            $pdo->exec("ALTER TABLE payroll_records DROP COLUMN {$legacy}");
        }
    }

    $extendedColumns = array_column($pdo->query('PRAGMA table_info(payroll_records)')->fetchAll(), 'name');
    foreach ([
        'holiday_premium_php' => 'REAL NOT NULL DEFAULT 0',
        'night_shift_differential_php' => 'REAL NOT NULL DEFAULT 0',
        'rest_day_premium_php' => 'REAL NOT NULL DEFAULT 0',
    ] as $column => $definition) {
        if (!in_array($column, $extendedColumns, true)) {
            $pdo->exec("ALTER TABLE payroll_records ADD COLUMN {$column} {$definition}");
        }
    }
};
