<?php

/**
 * Rebuilds the users table with application roles and employee linkage.
 *
 * This filename is retained for migration-history compatibility. It now owns
 * only the users table; the follow-up table migrations have separate files.
 */
return function (PDO $pdo) {
    $pdo->exec("
        CREATE TABLE users_new (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'employee'
                CHECK (role IN ('admin', 'hr', 'manager', 'employee', 'accountant')),
            status TEXT NOT NULL DEFAULT 'active'
                CHECK (status IN ('active', 'inactive')),
            employee_id INTEGER,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    $pdo->exec("
        INSERT INTO users_new (id, email, password, role, status, updated_at, created_at)
        SELECT id, email, password,
            CASE
                WHEN role = 'admin' THEN 'admin'
                WHEN role IN ('staff', 'hr') THEN 'hr'
                WHEN role = 'manager' THEN 'manager'
                WHEN role = 'accountant' THEN 'accountant'
                ELSE 'employee'
            END,
            status, updated_at, created_at
        FROM users
    ");
    $pdo->exec('DROP TABLE users');
    $pdo->exec('ALTER TABLE users_new RENAME TO users');

    // Migration 004 historically created this account; ensure fresh installs do too.
    $seedAdmin = $pdo->prepare("
        INSERT OR IGNORE INTO users (email, password, role)
        VALUES (?, ?, 'admin')
    ");
    $seedAdmin->execute([
        'root@admin.com',
        password_hash('admin1234', PASSWORD_DEFAULT),
    ]);
};
