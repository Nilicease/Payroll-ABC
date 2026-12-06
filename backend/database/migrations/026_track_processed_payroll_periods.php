<?php

/**
 * Records when payroll was processed so periods can display the correct stage.
 */
return function (PDO $pdo) {
    $columns = $pdo->query("PRAGMA table_info(payroll_periods)")
        ->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('processed_at', $columns, true)) {
        $pdo->exec("ALTER TABLE payroll_periods ADD COLUMN processed_at TEXT");
    }
    $pdo->exec("
        UPDATE payroll_periods
        SET processed_at = COALESCE(
            (SELECT MAX(updated_at) FROM payroll_records WHERE period_id = payroll_periods.id),
            CURRENT_TIMESTAMP
        )
        WHERE status = 'Pending'
          AND processed_at IS NULL
          AND EXISTS (SELECT 1 FROM payroll_records WHERE period_id = payroll_periods.id)
    ");
};
