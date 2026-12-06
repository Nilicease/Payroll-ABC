CREATE TABLE deductions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    amount_php REAL NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    rate_basis_points INTEGER NOT NULL DEFAULT 0
        CHECK (rate_basis_points >= 0 AND rate_basis_points <= 10000),
    monthly_cap_php REAL CHECK (monthly_cap_php IS NULL OR monthly_cap_php >= 0)
);
