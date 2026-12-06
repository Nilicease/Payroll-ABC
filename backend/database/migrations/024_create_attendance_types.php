<?php

/**
 * Adds configurable attendance classifications used in payroll calculations.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE attendance_types (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            pays_when_unworked INTEGER NOT NULL DEFAULT 0
                CHECK (pays_when_unworked IN (0, 1)),
            is_rest_day INTEGER NOT NULL DEFAULT 0
                CHECK (is_rest_day IN (0, 1)),
            active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        ALTER TABLE attendance_records
        ADD COLUMN attendance_type_id INTEGER
            REFERENCES attendance_types(id) ON DELETE SET NULL
    ");

    $insert = $pdo->prepare("
        INSERT INTO attendance_types (name, pays_when_unworked, is_rest_day)
        VALUES (?, ?, ?)
    ");
    foreach ([
        ['Regular workday', 0, 0],
        ['Rest day', 1, 1],
        ['Paid leave', 1, 0],
        ['Unpaid leave', 0, 0],
        ['Holiday', 1, 0],
    ] as $type) {
        $insert->execute($type);
    }

    $pdo->exec("
        UPDATE attendance_records
        SET attendance_type_id = (
            SELECT id FROM attendance_types
            WHERE name = CASE WHEN attendance_records.is_rest_day = 1
                THEN 'Rest day' ELSE 'Regular workday' END
        )
    ");
};
