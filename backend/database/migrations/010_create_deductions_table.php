<?php

/**
 * Creates deduction schedules and seeds the example schedules in deductions only.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS deductions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            amount_centavos INTEGER NOT NULL DEFAULT 0,
            active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1))
        )
    ");

    $seed = $pdo->prepare("
        INSERT OR IGNORE INTO deductions (code, name, amount_centavos)
        VALUES (?, ?, ?)
    ");
    $seed->execute(['SSS', 'SSS', 50000]);
    $seed->execute(['PHILHEALTH', 'PhilHealth', 25000]);
    $seed->execute(['PAGIBIG', 'Pag-IBIG', 20000]);
    $seed->execute(['TAX', 'Withholding tax', 0]);
};
