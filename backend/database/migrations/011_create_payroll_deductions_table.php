<?php

/**
 * Creates payroll_deductions only.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_deductions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            payroll_record_id INTEGER NOT NULL,
            deduction_id INTEGER,
            code TEXT NOT NULL,
            name TEXT NOT NULL,
            amount_centavos INTEGER NOT NULL,
            FOREIGN KEY (payroll_record_id) REFERENCES payroll_records(id) ON DELETE CASCADE,
            FOREIGN KEY (deduction_id) REFERENCES deductions(id) ON DELETE SET NULL
        )
    ");
};
