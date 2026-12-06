CREATE TABLE attendance_types (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    pays_when_unworked INTEGER NOT NULL DEFAULT 0 CHECK (pays_when_unworked IN (0, 1)),
    is_rest_day INTEGER NOT NULL DEFAULT 0 CHECK (is_rest_day IN (0, 1)),
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
