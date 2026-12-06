CREATE TABLE payroll_tax_brackets (
    sort_order INTEGER PRIMARY KEY CHECK (sort_order >= 0),
    upper_bound_php REAL,
    marginal_rate_basis_points INTEGER NOT NULL
        CHECK (marginal_rate_basis_points >= 0 AND marginal_rate_basis_points <= 10000)
);
