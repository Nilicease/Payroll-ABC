<?php

/**
 * Adds compensation fields to the employees table only.
 */
return function (PDO $pdo) {
    $columns = array_column($pdo->query('PRAGMA table_info(employees)')->fetchAll(), 'name');
    $fields = [
        'pay_type' => "ALTER TABLE employees ADD COLUMN pay_type TEXT NOT NULL DEFAULT 'monthly'
            CHECK (pay_type IN ('hourly', 'daily', 'monthly'))",
        'base_rate_centavos' => 'ALTER TABLE employees ADD COLUMN base_rate_centavos INTEGER NOT NULL DEFAULT 0',
        'allowance_centavos' => 'ALTER TABLE employees ADD COLUMN allowance_centavos INTEGER NOT NULL DEFAULT 0',
        'account_user_id' => 'ALTER TABLE employees ADD COLUMN account_user_id INTEGER',
    ];

    foreach ($fields as $column => $sql) {
        if (!in_array($column, $columns, true)) {
            $pdo->exec($sql);
        }
    }
};
