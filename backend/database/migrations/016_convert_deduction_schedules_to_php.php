<?php

/**
 * Stores configured deduction amounts as PHP-denominated floating-point values.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(deductions)')->fetchAll(), 'name');
    if (!in_array('amount_php', $columns, true)) {
        $pdo->exec('ALTER TABLE deductions ADD COLUMN amount_php REAL NOT NULL DEFAULT 0');
        if (in_array('amount_centavos', $columns, true)) {
            $pdo->exec('UPDATE deductions SET amount_php = amount_centavos / 100.0');
        }
    }
    if (in_array('amount_centavos', $columns, true)) {
        $pdo->exec('ALTER TABLE deductions DROP COLUMN amount_centavos');
    }
};
