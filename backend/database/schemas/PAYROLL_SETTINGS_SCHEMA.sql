CREATE TABLE payroll_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value REAL NOT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
