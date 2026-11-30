<?php

/**
 * Creates attendance_records only.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS attendance_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL,
            attendance_date TEXT NOT NULL,
            time_in TEXT,
            time_out TEXT,
            unpaid_break_minutes INTEGER NOT NULL DEFAULT 60,
            worked_hours REAL NOT NULL DEFAULT 0,
            overtime_hours REAL NOT NULL DEFAULT 0,
            tardiness_minutes INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL CHECK (status IN ('Present', 'Late', 'Absent', 'Overtime')),
            corrected_at TEXT,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
            UNIQUE(employee_id, attendance_date)
        )
    ");
};
