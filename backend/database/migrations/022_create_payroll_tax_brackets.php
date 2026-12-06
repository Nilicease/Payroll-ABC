<?php

/**
 * Stores editable annual income-tax bands used for payroll withholding.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_tax_brackets (
            sort_order INTEGER PRIMARY KEY CHECK (sort_order >= 0),
            upper_bound_php REAL,
            marginal_rate REAL NOT NULL CHECK (marginal_rate >= 0 AND marginal_rate <= 1)
        )
    ");

    $seed = $pdo->prepare("
        INSERT OR IGNORE INTO payroll_tax_brackets (sort_order, upper_bound_php, marginal_rate)
        VALUES (?, ?, ?)
    ");
    $brackets = [
        [0, 250000, 0],
        [1, 400000, 0.15],
        [2, 800000, 0.20],
        [3, 2000000, 0.25],
        [4, 8000000, 0.30],
        [5, null, 0.35],
    ];
    foreach ($brackets as $bracket) {
        $seed->execute($bracket);
    }
};
