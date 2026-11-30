<?php

/**
 * Adds complete shift timestamps and rest-day classification to attendance_records.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(attendance_records)')->fetchAll(), 'name');
    foreach ([
        'started_at' => 'TEXT',
        'ended_at' => 'TEXT',
        'is_rest_day' => 'INTEGER NOT NULL DEFAULT 0 CHECK (is_rest_day IN (0, 1))',
    ] as $column => $definition) {
        if (!in_array($column, $columns, true)) {
            $pdo->exec("ALTER TABLE attendance_records ADD COLUMN {$column} {$definition}");
        }
    }

    $pdo->exec("
        UPDATE attendance_records
        SET started_at = attendance_date || ' ' || time_in || ':00',
            ended_at = CASE
                WHEN time_out < time_in
                    THEN date(attendance_date, '+1 day') || ' ' || time_out || ':00'
                ELSE attendance_date || ' ' || time_out || ':00'
            END
        WHERE started_at IS NULL AND time_in IS NOT NULL AND time_out IS NOT NULL
    ");
};
