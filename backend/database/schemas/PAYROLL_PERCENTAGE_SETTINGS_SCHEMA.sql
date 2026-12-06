CREATE TABLE payroll_percentage_settings (
    setting_key TEXT PRIMARY KEY,
    basis_points INTEGER NOT NULL CHECK (basis_points >= 0),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
