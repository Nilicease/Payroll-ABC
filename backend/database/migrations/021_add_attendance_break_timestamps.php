<?php

/**
 * Stores the actual unpaid-break interval so payroll excludes those minutes
 * from wage premiums and night-shift calculations.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(attendance_records)')->fetchAll(), 'name');
    foreach (['break_started_at', 'break_ended_at'] as $column) {
        if (!in_array($column, $columns, true)) {
            $pdo->exec("ALTER TABLE attendance_records ADD COLUMN {$column} TEXT");
        }
    }
};
