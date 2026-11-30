CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    employee_number TEXT NOT NULL UNIQUE,
    first_name TEXT NOT NULL,
    middle_name TEXT,
    last_name TEXT NOT NULL,
    email TEXT UNIQUE,
    phone TEXT,
    sex TEXT CHECK (sex IN ('female', 'male', 'other', 'unspecified')),
    birthday TEXT,
    civil_status TEXT CHECK (civil_status IN ('single', 'married', 'widowed', 'divorced', 'seperated')),
    department_id INTEGER,
    position_id INTEGER,
    hire_date TEXT NOT NULL,
    employment_status TEXT NOT NULL DEFAULT 'active'
        CHECK (employment_status IN ('active', 'inactive', 'terminated')),
    pay_type TEXT NOT NULL DEFAULT 'monthly'
        CHECK (pay_type IN ('hourly', 'daily', 'monthly')),
    base_rate_php REAL NOT NULL DEFAULT 0,
    allowance_php REAL NOT NULL DEFAULT 0,
    account_user_id INTEGER,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
    FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE RESTRICT
);