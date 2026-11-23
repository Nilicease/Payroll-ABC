<?php

return function(PDO $pdo) {
    $sql = "
        CREATE TABLE IF NOT EXISTS positions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            position_name TEXT NOT NULL,
            department INTEGER,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,

            FOREIGN KEY (department) REFERENCES departments(id) ON DELETE RESTRICT
        );
    ";

    $pdo->exec($sql);
};