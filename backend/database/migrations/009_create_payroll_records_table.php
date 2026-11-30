<?php

/**
 * Creates payroll_records only.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payroll_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            period_id INTEGER NOT NULL,
            employee_id INTEGER NOT NULL,
            basic_pay_centavos INTEGER NOT NULL DEFAULT 0,
            overtime_pay_centavos INTEGER NOT NULL DEFAULT 0,
            allowance_centavos INTEGER NOT NULL DEFAULT 0,
            gross_pay_centavos INTEGER NOT NULL DEFAULT 0,
            total_deductions_centavos INTEGER NOT NULL DEFAULT 0,
            net_pay_centavos INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'Pending'
                CHECK (status IN ('Pending', 'Approved', 'Released')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (period_id) REFERENCES payroll_periods(id) ON DELETE RESTRICT,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT,
            UNIQUE(period_id, employee_id)
        )
    ");
};
