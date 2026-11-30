<?php

/**
 * Stores editable numeric payroll rates and time settings.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value REAL NOT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $seed = $pdo->prepare("
        INSERT OR IGNORE INTO payroll_settings (setting_key, setting_value)
        VALUES (?, ?)
    ");
    $seed->execute(['overtime_multiplier', 1.25]);
    $seed->execute(['night_shift_differential_rate', 0.10]);
    $seed->execute(['monthly_hours_divisor', 176.0]);
    $seed->execute(['regular_hours_per_day', 8.0]);
};
