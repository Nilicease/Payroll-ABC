<?php

/**
 * Ensures each employee can be linked to no more than one login account.
 */
return function (PDO $pdo) {
    $duplicates = $pdo->query("
        SELECT employee_id
        FROM users
        WHERE employee_id IS NOT NULL
        GROUP BY employee_id
        HAVING COUNT(*) > 1
    ")->fetchAll(PDO::FETCH_COLUMN);
    if ($duplicates !== []) {
        throw new RuntimeException('Duplicate employee account links must be resolved before applying migration 025.');
    }

    $pdo->exec("
        CREATE UNIQUE INDEX users_employee_id_unique
        ON users(employee_id)
        WHERE employee_id IS NOT NULL
    ");
};
