<?php

/**
 * Creates payroll_periods only.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_periods (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            period_type TEXT NOT NULL CHECK (period_type IN ('weekly', 'semimonthly', 'monthly')),
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'Pending'
                CHECK (status IN ('Pending', 'Approved', 'Released')),
            released_at TEXT,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(start_date, end_date)
        )
    ");
};
