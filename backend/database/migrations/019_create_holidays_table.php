<?php

/**
 * Stores configurable Philippine holiday classifications and multipliers.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS holidays (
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
            multiplier REAL NOT NULL CHECK (multiplier >= 0),
            active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(holiday_date)
        )
    ");
};
