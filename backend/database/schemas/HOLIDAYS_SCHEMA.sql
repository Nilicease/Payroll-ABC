CREATE TABLE holidays (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    holiday_date TEXT NOT NULL,
    holiday_type TEXT NOT NULL
        CHECK (holiday_type IN (
            'regular',
            'special_non_working',
            'special_working',
            'double_regular',
            'double_special_non_working'
        )),
    multiplier_basis_points INTEGER NOT NULL
        CHECK (multiplier_basis_points >= 0 AND multiplier_basis_points <= 100000),
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(holiday_date)
);
