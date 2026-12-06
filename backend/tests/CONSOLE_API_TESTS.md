# Console API Tests

Copy and paste these `curl` commands into a terminal to exercise individual API features. The examples use the PHP built-in web server and an isolated SQLite database so test data does not go into the project's normal database.

> These examples use the development seed account (`root@admin.com` / `admin1234`). Use only a local test server. Never use these credentials or the commands against production.

## 1. Start a test API server

In **Terminal 1**, from the repository root:

```bash
mkdir -p /tmp/payroll-console-test
cd backend
export PAYROLL_DB_PATH=/tmp/payroll-console-test/payroll.sqlite
php database/migration.php
php -S 127.0.0.1:8000 -t . index.php
```

Keep this terminal open while testing. The server uses the test database path exported in this terminal.

In **Terminal 2**, set up the API URL, cookie jar, and a helper for subsequent requests:

```bash
API=http://127.0.0.1:8000
COOKIE_JAR=/tmp/payroll-console-test/cookies.txt

api() {
  curl --silent --show-error --include \
    --cookie "$COOKIE_JAR" \
    --cookie-jar "$COOKIE_JAR" \
    -H 'Accept: application/json' \
    -H 'Content-Type: application/json' \
    "$@"
}
```

The helper prints the HTTP status and JSON response. Keep using the same terminal so the shell variables and helper remain available.

## 2. Sign in and check the session

Run the login request first. It saves the PHP session cookie for authenticated calls:

```bash
curl --silent --show-error --include \
  --cookie-jar "$COOKIE_JAR" \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  --data-raw '{"email":"root@admin.com","password":"admin1234"}' \
  "$API/login"
```

Expected: HTTP `200`, `"status":"success"`, and the session cookie in the response headers.

```bash
api "$API/whoami"
```

Expected: HTTP `200` and the signed-in user with role `admin`.

## 3. Create and search an employee

```bash
api -X POST "$API/employees" \
  --data-raw '{
    "employee_number":"CONSOLE-EMP-001",
    "first_name":"Console",
    "last_name":"Tester",
    "hire_date":"2026-01-15",
    "pay_type":"monthly",
    "base_rate":10000,
    "allowance":500
  }'
```

Copy the `data.id` from the response and set it below. This ID is used by attendance and payslip requests.

```bash
EMPLOYEE_ID=1
api "$API/employees?search=CONSOLE-EMP-001"
```

The employee list should contain the new employee. Money values are PHP, not centavos.

## 4. Record attendance

Record a regular shift. Change `employee_id` if the created employee's ID is not `1`.

```bash
api -X POST "$API/attendance" \
  --data-raw "{
    \"employee_id\":$EMPLOYEE_ID,
    \"attendance_date\":\"2026-12-10\",
    \"time_in\":\"08:00\",
    \"time_out\":\"17:00\",
    \"scheduled_start\":\"08:00\",
    \"unpaid_break_minutes\":60,
    \"unpaid_break_start\":\"12:00\",
    \"unpaid_break_end\":\"13:00\",
    \"is_rest_day\":false
  }"
```

Expected: HTTP `200`, a `Present` status, and 8 worked hours.

Record a shift crossing into the configured holiday date:

```bash
api -X POST "$API/attendance" \
  --data-raw "{
    \"employee_id\":$EMPLOYEE_ID,
    \"attendance_date\":\"2026-12-24\",
    \"time_in\":\"22:00\",
    \"time_out\":\"06:00\",
    \"scheduled_start\":\"22:00\",
    \"unpaid_break_minutes\":0,
    \"is_rest_day\":false
  }"
```

Expected: the returned `started_at` is on December 24 and `ended_at` is on December 25.

List this employee's attendance:

```bash
api "$API/attendance?employee_id=$EMPLOYEE_ID"
```

## 5. Configure a holiday

```bash
api -X POST "$API/holidays" \
  --data-raw '{
    "name":"Console Test Regular Holiday",
    "holiday_date":"2026-12-25",
    "holiday_type":"regular"
  }'
```

Expected: HTTP `200` and a default `multiplier` of `2`. Supported types are `regular`, `special_non_working`, `special_working`, `double_regular`, and `double_special_non_working`.

```bash
api "$API/holidays"
```

Expected: the configured holiday appears in `data.holidays`. A date can only be configured once in this test database.

## 6. Create and process a payroll period

Create a period covering the overnight shift:

```bash
api -X POST "$API/payroll/periods" \
  --data-raw '{
    "name":"Console holiday test",
    "period_type":"weekly",
    "start_date":"2026-12-24",
    "end_date":"2026-12-25"
  }'
```

Copy the returned `data.id` into `PERIOD_ID`:

```bash
PERIOD_ID=1
api "$API/payroll/periods"
```

Process payroll and review the saved register:

```bash
api -X POST "$API/payroll/process" \
  --data-raw "{\"period_id\":$PERIOD_ID}"

api "$API/payroll/register?period_id=$PERIOD_ID"
```

For payroll calculations, missing attendance on Monday through Friday is
treated as unpaid absence after the employee's hire date. Weekends and
configured active holidays are excluded. This does not create an attendance
record.

To recalculate a processed, unapproved period after correcting attendance or
payroll settings, use the explicit reprocess route:

```bash
api -X POST "$API/payroll/reprocess" \
  --data-raw "{\"period_id\":$PERIOD_ID}"
```

The regular process route cannot be used a second time. Approved and released
periods cannot be reprocessed.

Check `basic_pay_php`, `holiday_premium_php`, `night_shift_differential_php`, `gross_pay_php`, and `net_pay_php` in the register. The exact values depend on the employee rate, configured deductions, attendance, and holiday.

## 7. Review payslip and reports

```bash
api "$API/payslip?employee_id=$EMPLOYEE_ID&period_id=$PERIOD_ID"
api "$API/reports/remittance?period_id=$PERIOD_ID"
api "$API/reports/attendance?start_date=2026-12-01&end_date=2026-12-31"
api "$API/reports/department-cost?period_id=$PERIOD_ID"
```

The API returns each result in the common JSON response envelope (`status`, `message`, `data`, `errors`, and `meta`).
The attendance report includes both its status summary and employee-level `details`, which can be exported from Operations as an Excel-compatible CSV file.

## 8. Approve and release payroll

Approval and release are separate lifecycle steps:

```bash
api -X POST "$API/payroll/approve" \
  --data-raw "{\"period_id\":$PERIOD_ID}"

api -X POST "$API/payroll/release" \
  --data-raw "{\"period_id\":$PERIOD_ID}"
```

Expected: the first response has status `Approved`; the second has status `Released`.

Try processing it again:

```bash
api -X POST "$API/payroll/process" \
  --data-raw "{\"period_id\":$PERIOD_ID}"
```

Expected: HTTP `422` because released payroll is locked.

## 9. Test authorization and validation

An admin can list users:

```bash
api "$API/users"
```

A request without a session cookie should be rejected. This command deliberately does not use the `api` helper:

```bash
curl --silent --show-error --include \
  -H 'Accept: application/json' \
  "$API/employees"
```

Expected: HTTP `401` and `"status":"not-authenticated"`.

Invalid employee data should return HTTP `422` with field names in `errors`:

```bash
api -X POST "$API/employees" \
  --data-raw '{"employee_number":"","first_name":"","last_name":"","hire_date":""}'
```

## 10. Sign out

```bash
api -X POST "$API/logout"
api "$API/whoami"
```

Expected: logout succeeds, then `/whoami` returns HTTP `401`.

## Reset the isolated test database

Stop the server with `Ctrl+C` in Terminal 1. To start over with a clean database:

```bash
rm -f /tmp/payroll-console-test/payroll.sqlite \
  /tmp/payroll-console-test/payroll.sqlite-shm \
  /tmp/payroll-console-test/payroll.sqlite-wal \
  /tmp/payroll-console-test/cookies.txt
```

Then repeat Section 1 to migrate a fresh database and restart the server. These paths are specific to the temporary test directory; do not replace them with a project or production database path.
