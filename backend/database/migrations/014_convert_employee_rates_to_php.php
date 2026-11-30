<?php

/**
 * Stores employee compensation rates as floating-point Philippine pesos.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(employees)')->fetchAll(), 'name');
    if (!in_array('base_rate_php', $columns, true)) {
        $pdo->exec('ALTER TABLE employees ADD COLUMN base_rate_php REAL NOT NULL DEFAULT 0');
        if (in_array('base_rate_centavos', $columns, true)) {
            $pdo->exec('UPDATE employees SET base_rate_php = base_rate_centavos / 100.0');
        }
    }
    if (!in_array('allowance_php', $columns, true)) {
        $pdo->exec('ALTER TABLE employees ADD COLUMN allowance_php REAL NOT NULL DEFAULT 0');
        if (in_array('allowance_centavos', $columns, true)) {
            $pdo->exec('UPDATE employees SET allowance_php = allowance_centavos / 100.0');
        }
    }

    foreach (['base_rate_centavos', 'allowance_centavos'] as $legacyColumn) {
        if (in_array($legacyColumn, $columns, true)) {
            $pdo->exec("ALTER TABLE employees DROP COLUMN {$legacyColumn}");
        }
    }
};
