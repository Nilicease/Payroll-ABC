# Payroll Management System — Backend Development Plan

> **Backend only. Monolith. Not MVC. Built on SOLID. Output is JSON and console for now.**
> Section 15 documents how a future frontend should call the existing JSON API. It does not implement screens or frontend code.
> Built from the project documents (Chapter 1, Chapter 3, and the module feature notes).
> The documents give no deadline, so sprints have order but no dates.
> Items marked **(confirm)** need a team decision before they are built.

---

## 1. Project at a glance

| Item | Detail |
|---|---|
| Goal | Let the person in charge check hours worked, overtime, and deductions before salaries are released |
| Type | Backend application run from the console |
| Architecture | Monolith, organized by feature, not MVC |
| Design principle | SOLID (Section 2.3) |
| Output (for now) | **JSON** for machines and tests, **console text** for people |
| Output (later) | CSV, PDF, and an HTTP interface can be added without touching business rules |
| Users | Administrator (main), HR/Payroll, Manager, Employee (views own payslips) |
| Stack | PHP (command line), SQLite |
| Operating system | Windows 10 or 11 |
| Method | Agile SDLC, six phases with a feedback loop |
| Core formula | Gross Pay − Deductions = Net Pay |

**Analogy:** Picture a restaurant kitchen with no dining room yet. The cooks still cook, the pantry still stores, and every dish still comes out on a plate. For now the plate is either a text printout (console) or a labeled box of data (JSON). Later the same kitchen can serve a dining room, a delivery app, or a printed menu, because the cooking never depended on how the dish is served.

---

## 2. Architecture

### 2.1 Monolith, not MVC
- **Monolith:** one codebase, one application, one SQLite database, deployed as one unit.
- **Not MVC:** no Model, View, and Controller split. The code is grouped by **feature** (employees, attendance, payroll), and each feature holds its own parts.

**Analogy:** MVC groups all typists in one room and all accountants in another. This plan groups by department, so the payroll department has its own typist, accountant, and clerk inside it.

### 2.2 How a command travels
1. The user types a command in the console, or feeds commands from a script file.
2. The **command router** matches it to the right module's **command handler**.
3. The handler turns the typed input into a plain request and passes it to a **use case**.
4. A shared **session and role check** runs, then **validation**.
5. The use case runs the work. It asks **rules** to calculate and asks **storage contracts** to read or write data.
6. The use case returns a **result** (data or an error). It never prints anything itself.
7. The **output formatter** (JSON or console) turns the result into text for the terminal. Important actions also write an audit log line.

**Analogy:** A waiter takes the order (handler), the kitchen cooks (use case and rules), the pantry supplies ingredients (storage), and a plating station arranges the dish (formatter). The chef never walks out to talk to the diner, and the waiter never cooks.

### 2.3 SOLID applied to this system

#### S — Single Responsibility: one reason to change per component
**How it happens:** Each component does one job. Calculating hours, deciding attendance status, adding up earnings, saving a record, and printing a result are five separate components. When the SSS table changes, only the SSS rule changes. When a report layout changes, only its formatter changes.

**Analogy:** A kitchen with stations: one person chops, one grills, one plates. Changing the plating style does not mean retraining the grill cook.

**Payroll examples**
- Hours calculator: turns time in and time out into worked hours, nothing else.
- Attendance status classifier: decides Present, Late, Absent, or Overtime, nothing else.
- Payroll processor: only sequences the steps for one period.
- Payslip builder: only assembles payslip data from saved records.

**Check:** if a change request touches two unrelated components, one of them is doing too much.

#### O — Open/Closed: add by adding, not by editing
**How it happens:** Earnings and deductions are lists of separate **rules**. The payroll processor runs whatever rules are registered. Adding a rule means writing one new rule and registering it. The processor and the existing rules stay untouched. The same applies to output: a CSV or PDF formatter is added beside the JSON and console ones.

**Analogy:** A power strip. Plug in a new appliance without rewiring the house.

**Rule families**
- Earning rules: basic pay, overtime, holiday, rest day, graveyard shift (night differential), allowance.
- Deduction rules: SSS, PhilHealth, Pag-IBIG, withholding tax, late, absence.
- Future examples that need no processor change: loan deduction, bonus, 13th month pay.

**Check:** adding a rule must not edit any file that already works.

#### L — Liskov Substitution: any replacement must behave like the original
**How it happens:** Every rule follows the same contract, so the processor can swap one for another without surprises. The contract for a rule:
- Same input always gives the same output.
- It reads nothing from the database or console. Needed data, such as a contribution table, is handed in with the input.
- It never changes its input.
- It returns an amount with a label and a category (earning or deduction).
- It handles zero hours and empty periods without failing.

The same idea covers storage: the SQLite storage and the in-memory test storage must give identical answers to identical questions. Both formatters must present the same data without changing it.

**Analogy:** A replacement bulb must fit the socket and light up. A bulb that fits but blows the fuse breaks the promise of "a bulb."

**Check:** one shared **contract test suite** runs against every rule, every storage implementation, and every formatter. A newcomer that fails the suite is rejected.

#### I — Interface Segregation: many small contracts, not one big one
**How it happens:** Components depend on narrow contracts that expose only what they need, not one giant "payroll database" with every method.

| Contract | Only does | Used by |
|---|---|---|
| Employee reader | Find and list employees | Payroll, attendance, reports |
| Employee writer | Add, edit, deactivate | Employee module only |
| Attendance reader | List attendance by employee and date range | Payroll, reports |
| Attendance writer | Save attendance | Attendance module only |
| Deduction schedule reader | Read contribution and tax tables | Payroll |
| Payroll record writer | Save computed payroll | Payroll module only |
| Payroll record reader | Read saved payroll | Payslips, reports |
| Audit writer | Add a log line | Any module that records activity |
| Clock | Give the current time | Session timeout, attendance, tests |
| Output formatter | Turn a result into text | Every command |

Reports receive read-only contracts, so a report can never change payroll data by accident.

**Analogy:** Keycards per door instead of one master key. The coffee-window staff get a card for the coffee window only.

**Check:** if a component receives a contract with methods it never uses, split the contract.

#### D — Dependency Inversion: depend on contracts, not tools
**How it happens:** Use cases and rules know only the contracts, never SQLite or the console. One **startup file** (the wiring point) builds the real SQLite storage and real formatters and hands them in. Tests hand in in-memory fakes instead.

**Analogy:** A lamp asks for a standard wall socket, not for a specific power plant. The wall decides whether the power comes from solar or the grid.

**Why it matters here:** it lets the team start with the console and JSON today, then add an HTTP interface, CSV, or PDF later by writing new input and output pieces. The rules and use cases do not change.

**Check:** no rule or use case may mention SQLite, the console, or a file path.

### 2.4 Output: JSON and console

Every use case returns one **result**. The formatter decides how it looks.

| | JSON output | Console output |
|---|---|---|
| Audience | Tests, scripts, future frontends | People at the terminal |
| Shape | One standard envelope: status (success or error), message, data, list of errors, and meta (time, pay period) | Readable text: aligned tables, a payslip layout, short error sentences |
| Selected by | An output option on the command | Default |

- The envelope is identical for every module, so a test can read any reply the same way.
- Console errors are short and name the problem and the field.
- The program ends with a success or error exit code, so scripts can detect failures.
- **Money rule:** store amounts in PHP-denominated REAL fields and use floating-point rates. Round monetary components to two decimal places before totaling; payroll outputs remain in PHP.
- **File outputs (CSV, PDF) are out for now.** Payslip "print" and report "export" mean console text or JSON.

### 2.5 Folder outline (structure only)

```
payroll-system/
  start/              startup wiring: builds real tools and hands them to the modules
  src/
    core/             command router, result and error envelope, session, validation, settings
      output/         JSON formatter, console formatter
    modules/
      auth/           commands, use cases, contracts, storage
      users/
      employees/
      attendance/     hours calculator, status classifier
      payroll/        processor, earning rules, deduction rules
      payslips/       payslip builder
      reports/
      audit/
    database/         SQLite connection, table definitions, starting data, backup tools
  storage/            logs, backup copies
  tests/              rule tests, contract tests, command test scripts
  docs/               command reference, diagrams, decisions
```

Inside each module: **commands** (typed input), **use cases** (the work), **rules** (the calculations), **contracts** (the narrow promises), and **storage** (the real SQLite parts).

### 2.6 Rules that keep the monolith clean
- Only the owning module writes its own tables.
- Other modules read through the owner's reader contract, never straight from its tables.
- Rates, multipliers, and contribution tables live in the database, not inside rules.
- Use cases return results and never print. Only formatters print.
- Every module uses the same result envelope.
- Business rules never mention SQLite, the console, or files.

**Analogy:** Departments in one building share files only through the records clerk, and only the clerk touches the filing cabinets.

---

## 3. Scope

**In scope**
- Employee records and attendance/timekeeping
- Salary and overtime computation
- Statutory deductions: SSS, PhilHealth, Pag-IBIG, withholding tax
- Payslip data and payslip printout
- Payroll summaries and reports for administrators, HR/payroll officers, and employees
- JSON and console output

**Out of scope for now**
- **Any frontend:** pages, screens, styling, browser scripts
- **HTTP/web server interface**
- **CSV and PDF file output**
- Automated bank-to-bank or e-wallet transfers (salary release is done separately by authorized staff)
- Biometric hardware
- Recruitment and onboarding
- Filing taxes directly with government portals

**Limitations to state in the paper:** used through the console until other interfaces are added, security risk is never zero, backups depend on available storage.

---

## 4. Open decisions (resolve before Sprint 1)

| # | Issue | Recommended decision |
|---|---|---|
| 1 | The database section says **eight** tables but lists **seven**. | Add **AuditLog** as the eighth. A Holiday table is optional and useful for holiday pay. |
| 2 | The flowchart shows **administrator-only** login, but the features list four roles and a test case expects employees to be blocked from admin functions. | Build admin-only first, with the role check in place. Turn on HR, Manager, and Employee roles in Sprint 8. |
| 3 | Attendance "Key Features" lists **Working Hours** and **Overtime** twice. | Merge into one entry each. |
| 4 | The Notification System mentions **leave requests**, but there is no leave module. | Cut leave notifications. Keep payroll status alerts as stored records that a command can list. |
| 5 | Reports mention **bank-ready files** and **BIR forms**, while scope excludes bank transfers and tax filing. | Stretch goals only, and only after CSV exists. |
| 6 | The sample attendance table silently deducts a **1-hour break**. | Write it as an explicit rule: unpaid 1-hour break. |
| 7 | No rule exists for **grace period**, **daily-rate divisor**, or **shift start**. | Decide and document them (Section 7). |
| 8 | "Employee Management" includes **deleting** records. | Deactivate instead, so old payroll history stays intact. |
| 9 | Chapter 3 lists **HTML, CSS, JavaScript**, a browser-based client, a **dashboard**, and a **PHP web server**. | Update the paper: remove front-end languages and the web server, change the client to "a terminal," and replace "dashboard" with "authenticated command session." |
| 10 | "Web-based" no longer describes the first release. | Reword the title and objectives to "backend payroll system," with a web interface listed as future work. |
| 11 | Login has no browser, so a session needs another form. | Use an **interactive console session**: the program stays open, remembers the logged-in user in memory, and ends the session on logout or inactivity timeout. Commands can also be read from a script file for testing **(confirm)**. |
| 12 | "Download or print" for payslips and "export" for reports need a format. | For now: console text and JSON. CSV and PDF arrive later as new formatters **(confirm)**. |
| 13 | The "Usability" criterion assumes a screen. | Redefine it as clarity: readable console messages, consistent JSON, and a written command reference **(confirm)**. |
| 14 | Money handling is not defined. | PHP-denominated amounts and float rates; round each monetary component to two decimal places before totaling. |

---

## 5. Modules: what each does and how it happens

### 5.1 Authentication and Authorization (includes sessions and RBAC)

**How it happens**
1. The user enters email and password in the login command.
2. The use case asks the user-account reader for the account and checks the password.
3. On a match, a session starts and holds the user's identity and role in memory.
4. Every later command passes through the shared session and role check before any work starts.
5. Logout, or inactivity measured by the clock, ends the session, and the next command is refused.

**SOLID touchpoints:** the clock contract makes timeout testable without waiting. The role check is one shared component, not copied into each module.

**Analogy:** A security guard checks your ID once and hands you a visitor badge. Each door then reads the badge to see whether your role may enter.

**Done when:** AU-01 to AU-05 pass.

### 5.2 Employee Management

**How it happens**
1. The user supplies the employee details (ID such as EMP-001, name, position, pay type, rate, allowance, status), by prompts or a JSON file.
2. Validation checks required fields and formats. Incomplete data is refused with a message.
3. The employee writer saves the record.
4. List and search commands narrow results. Edit updates the record. Deactivate flips the status to inactive.

**Analogy:** An HR filing cabinet. A departing employee's folder moves to the "inactive" drawer instead of the shredder, because past payslips still point to it.

**Done when:** EM-01 to EM-05 pass.

### 5.3 Attendance Management

**How it happens**
1. The user submits time in and time out for an employee, because biometric devices are out of scope.
2. The **hours calculator** computes total hours minus the unpaid break.
3. The **status classifier** compares time in with the shift start and hours with the regular 8 hours, then assigns Present, Late, Absent, or Overtime.
4. The attendance writer saves the record. Payroll reads it later through the attendance reader.

**SOLID touchpoints:** hours calculation and status classification are separate, so a grace-period change only touches the classifier.

**Analogy:** A gate logbook with two clerks: one counts hours, one stamps the verdict.

**Rules to confirm:** shift start time, grace period, unpaid break, regular hours per day.

**Worked example from the documents (1-hour break deducted):**

| Employee | In | Out | Hours | Status | Why |
|---|---|---|---|---|---|
| Juan Dela Cruz | 8:00 AM | 5:00 PM | 8 | Present | 9 hrs on site − 1 hr break |
| Maria Santos | 8:30 AM | 5:00 PM | 7.5 | Late | 30 minutes after an 8:00 start |
| Pedro Reyes | none | none | 0 | Absent | no record for the day |
| Ana Garcia | 7:30 AM | 5:30 PM | 9 | Overtime | 1 hour beyond the regular 8 |

**Done when:** AT-01 to AT-05 pass.

### 5.4 Payroll Processing

**How it happens**
1. The user creates a payroll period: weekly, every 15th day, or monthly.
2. A process command asks the employee and attendance readers for every active employee and their records in the date range.
3. For each employee, the processor builds one input package: rates, hours, status, premiums, and the contribution tables from the schedule reader.
4. It runs every registered **earning rule**, which gives gross pay.
5. It runs every registered **deduction rule** (late, absence, SSS, PhilHealth, Pag-IBIG, tax), which gives total deductions. Net pay is gross minus deductions.
6. The payroll record writer saves each result, with each deduction stored on its own line.
7. A review command returns the summary. Status moves Pending → Approved → Released.
8. A released period is locked, so numbers cannot silently change.

**SOLID touchpoints:** the processor never contains a salary formula. Formulas live in rules, so a new rule is a new piece, not a processor edit.

**Analogy:** A kitchen recipe where each ingredient step is its own card. The cook reads all cards in the box, so adding a card changes the dish without rewriting the recipe book.

**Done when:** PAY-01 to PAY-07 pass.

### 5.5 Payslip Generation

**How it happens**
1. The user asks for an employee's payslip for a pay period.
2. The payslip builder reads the **saved** payroll record and its deductions through the payroll record reader. It does not recompute.
3. It assembles employee information, earnings, deductions, and net pay into a result.
4. The formatter prints it as a console payslip layout or as JSON.
5. If no payroll record exists, the result is a clear "no payslip available" message.

**Analogy:** A receipt printed from the till's record. It never re-adds the items, so it always matches what was charged.

**Done when:** PS-01 to PS-05 pass, with "supported format" meaning console text and JSON.

### 5.6 Payroll History and Reports

**How it happens**
1. When a pay period is finalized, its records become part of the archive.
2. The user filters by date range, cutoff, department, status, or employee.
3. Report use cases use **read-only** contracts to build the payroll register, attendance and overtime summary, government contribution summaries (SSS, PhilHealth, Pag-IBIG), and department cost breakdown.
4. The frontend displays summaries and detailed rows and can export payroll results as Excel-compatible CSV.
5. Access is restricted by role: Admin and Accountant can access payroll reports; HR is limited to attendance reports, and employees see only their own payslips.

**Analogy:** An archive room with an index card system. Everything ever filed can be found by date, department, or name.

**Done when:** RP-01 to RP-05 pass, with "export or print" meaning console text and JSON.

### 5.7 Supporting features

| Feature | How it happens | Analogy | Priority |
|---|---|---|---|
| User and account management | Admin creates, edits, deactivates accounts and assigns roles | The receptionist issuing and cancelling visitor badges | Core |
| Data validation | Every command's input is checked for required fields and format before any work starts | A checkpoint that turns away incomplete paperwork | Core |
| Search and filtering | Options on list commands narrow results by name, ID, date, status | A library catalog | Core |
| Audit logging | Each create, edit, approve, or release goes through the audit writer: who, what, and when | Security camera footage | Important |
| Backup and recovery | The database file is copied to a backup drive on a schedule and can be restored, run as an admin task | A spare copy of the keys kept off-site | Important |
| Notifications | Payroll status changes are saved as records that a command can list | A message left on the front desk | Optional |

---

## 6. Command outline and standard replies (proposed)

Names show the shape only. Final names are set in Sprint 1. Each command can return JSON or console text.

| Module | Commands | Purpose | Access |
|---|---|---|---|
| Auth | login, logout, whoami | Start session, end session, show current user | Everyone |
| Dashboard | view | View the dashboard | Admin only |
| Users | list, add, edit, set-status | Manage accounts and roles | Admin |
| Employees | list/search, view | View employee records | Admin, HR, Manager, Accountant |
| Employees | add, edit, set-status | Manage employee records; HR cannot change an existing employee email | Admin, HR |
| Attendance | record, correct | Enter and correct time in/out | Admin, HR |
| Attendance | list | View attendance records | Admin, HR, Manager |
| Departments and positions | list | View organization structure | Admin, HR, Manager |
| Departments and positions | add, edit, delete | Manage organization structure | Admin, HR |
| Payroll rules | view, edit | Configure payroll rules | Admin, Accountant |
| Payroll | create-period, process, review, approve, release, reprocess, delete | Run and control payroll | Admin, Accountant; not HR |
| Payroll | list-periods | List periods and lifecycle statuses | Staff roles; Employee sees only periods with their own saved payslip |
| Payslips | show, export | View a saved payslip | Admin, Accountant; Employee (own only) |
| Reports | payroll-register, remittance, department-cost | Payroll and statutory reports | Admin, Accountant; not HR |
| Reports | attendance | Attendance summaries and details | Admin, HR, Manager, Accountant |
| Holidays | list, edit, delete | View and maintain existing holidays | Admin, HR, Accountant |
| Holidays | add | Create a holiday | Admin, Accountant; not HR |
| Profile | change-password | Change the signed-in user's password | All roles |
| Profile | edit-account-details, email, manage-users | Manage account details and email | Admin only |
| Audit | list | Review activity | Admin |

**Standard result statuses**

| Situation | Result |
|---|---|
| Success | Success status with the data |
| Missing or badly formatted data (EM-05, PAY-07) | Error status with a list of what is wrong |
| Not logged in or wrong credentials (AU-02) | Not-authenticated error |
| Logged in without permission (AU-04, AU-05) | Not-permitted error |
| Record not found (PS-05) | Not-found message |

When an HTTP interface is added later, each command becomes a request with the same result envelope.

---

## 7. Payroll rules to confirm

Write the final rules in the paper and keep every rate editable in the database, so a rule change never touches the calculation components.

**Plain-language formulas (proposed)**
- Basic pay = rate × days or hours worked in the period
- Overtime pay = overtime hours × hourly rate × overtime multiplier
- Gross pay = basic + overtime + premiums + allowances
- Late deduction = late minutes × per-minute rate
- Absence deduction = absent days × daily rate
- Net pay = gross − late/absence deductions − statutory deductions

**Payroll calculation rules**
- Monthly employees receive the configured monthly base salary; hourly and daily employees are paid for their regular worked hours.
- Overtime defaults to 125% after eight worked hours in a shift. Holiday and rest-day rates combine with overtime where applicable.
- Worked time is split by calendar date, so an overnight shift can have different holiday rates on either side of midnight. Recorded unpaid-break intervals are excluded from worked and premium hours.
- Night shift differential defaults to an additional 10% of the applicable rate for each worked hour from 10 PM through 6 AM.
- Holiday multipliers are configurable by date: regular 200%, special non-working 130%, special working 100%, double regular 300%, and double special non-working 150%.
- A rest day defaults to 130%; the rest-day premium combines with the applicable holiday rate, and night differential applies to that combined rate.

These are general minimum-rate examples for covered employees. Verify current DOLE/NWPC guidance and company policy before production use.

**Statutory deductions:** SSS, PhilHealth, and Pag-IBIG contribution tables and the withholding tax brackets change over time. Load the current schedules into the Deductions table when building, and re-check them before the final demo. The sample payslip uses flat amounts (₱500, ₱250, ₱200, tax ₱0) for illustration.

**Worked example from the documents (Nov 1–15, 2026):**

| Earnings | Amount | Deductions | Amount |
|---|---|---|---|
| Basic salary | ₱10,000 | SSS | ₱500 |
| Overtime pay | ₱1,000 | PhilHealth | ₱250 |
| Allowance | ₱500 | Pag-IBIG | ₱200 |
| **Gross pay** | **₱11,500** | Tax | ₱0 |
| | | **Total deductions** | **₱950** |

Net pay = ₱11,500 − ₱950 = **₱10,550**. Use this as the first automated check for PAY-05.

---

## 8. Data design

| Table | Purpose | Linked to |
|---|---|---|
| UserAccount | Credentials, role, active status | Employee |
| Employee | Personal and job information, pay rate, status | UserAccount, AttendanceRecord, PayrollRecord |
| AttendanceRecord | Time in, time out, hours, overtime, tardiness, status | Employee |
| PayrollPeriod | Coverage dates and type of a payroll cycle | PayrollRecord |
| PayrollRecord | Computed earnings, gross, net, approval status | Employee, PayrollPeriod |
| Deductions | Deduction types and their rules and schedules (SSS, PhilHealth, Pag-IBIG, tax) | PayrollDeduction |
| PayrollDeduction | Actual deduction amounts applied to one payroll record | PayrollRecord, Deductions |
| AuditLog (proposed 8th) | Who did what and when | UserAccount |

**How the tables connect:** One employee has many attendance records and many payroll records. One pay period has many payroll records. Each payroll record can have several deductions, and PayrollDeduction is the bridge that ties a payroll record to each deduction type with its amount.

**Analogy:** Three binders: a people binder (Employee), a daily attendance binder, and a payroll binder. The bridge table is the sticky tabs tying each payroll page to the deduction rules it used.

The database follows normalization: each fact is stored once and keys link the tables, so data stays consistent.

---

## 9. How data travels

1. A user logs in. The use case reads UserAccount through the account reader and opens a session.
2. Employee commands write to and read from Employee through the employee contracts.
3. Attendance commands write to AttendanceRecord, linked to an employee.
4. A payroll process command **reads** Employee (rates), AttendanceRecord (hours), and Deductions (schedules), runs the rules, then **writes** PayrollRecord and PayrollDeduction inside a PayrollPeriod.
5. Payslip and report commands only **read** stored payroll data.
6. Every use case hands its result to the output formatter. Important actions also write to the audit log.

**Analogy:** Water pipes. Employee and attendance data flow in, the payroll pump combines them, and the finished results flow out through the payslip tap and the report tap. Nothing flows backward, so a payslip cannot quietly change an old result.

---

## 10. Build plan (Agile sprints)

Each sprint ends with its matching test cases, so errors are found while the work is fresh. Findings feed back into earlier sprints through the feedback loop.

| Sprint | SDLC phase | Focus | Delivers | Tests |
|---|---|---|---|---|
| 0 | Planning, Requirements Analysis | Settle open decisions (Section 4), fix payroll rules (Section 7), set up the project folder and PHP command line | Signed-off requirements | — |
| 1 | System Design | Finalize ERD and DFD, create the SQLite database, define the small contracts (Section 2.3, I), fix the command outline, result envelope, and folder structure | Database file, diagrams, contract list, command outline | — |
| 2 | Development | Startup wiring, command router, result envelope, JSON and console formatters, validation, clock, session, login, role check (Admin only active), shared contract test suite | Working login and an empty command for every module | AU-01 to AU-05 |
| 3 | Development | Employee Management with search and deactivate | Employee commands | EM-01 to EM-05 |
| 4 | Development | Hours calculator, status classifier, attendance recording and history | Attendance commands | AT-01 to AT-05 |
| 5 | Development | Payroll (largest sprint): periods, processor, earning rules, deduction rules, review, approval, lock | Payroll runs for multiple employees | PAY-01 to PAY-07, rule contract tests |
| 6 | Development | Payslip builder and printout | Payslip command | PS-01 to PS-05 |
| 7 | Development | Payroll archive, reports, filters, JSON and console output | Reports and history commands | RP-01 to RP-05 |
| 8 | Development | Enable HR, Manager, and Employee roles; user management; audit log; backup and restore; optional notifications | Full access control and safety features | AU-04, AU-05 again, plus audit and backup checks |
| 9 | Testing and Evaluation | Integration testing (attendance → payroll → payslip), then user acceptance testing, then fixes | Test results and questionnaire results | All 32 cases, UAT |
| 10 | Implementation and Maintenance | Final setup, user orientation, command reference, handover | Released system | — |
| Future | — | HTTP interface, CSV and PDF formatters, frontend | New input/output pieces, no rule changes | — |

**Why payroll comes after employees and attendance:** payroll reads both, so it cannot be tested until they exist. Building it earlier is like cooking before shopping.

**Why contracts and wiring come in Sprints 1 and 2:** every later module plugs into them. Pouring the foundation after the walls would force the walls to be rebuilt.

---

## 11. Testing and evaluation

### 11.1 Methods
- **Unit testing:** each rule, calculator, and classifier alone, using in-memory test storage and a fake clock.
- **Contract testing (from SOLID):** one shared suite checks every rule, every storage implementation, and every formatter against its contract.
- **Integration testing:** modules together, for example attendance flowing into salary into a payslip.
- **User acceptance testing (UAT):** selected users run real scenarios.

**How testing happens without a frontend:** tests run as console commands or script files, each paired with the expected JSON result. Original wording adapts: "displays a message" becomes "returns a message," and "returns to the login page" becomes "the next command is refused."

**Why this is easy here:** because rules and use cases depend on contracts (Dependency Inversion), tests can swap in fake storage and a fake clock. Testing a 30-minute inactivity timeout takes a moment, not 30 minutes.

### 11.2 Functional test cases (32 total)

| Module | Cases | Covers |
|---|---|---|
| Employee Management | EM-01 to EM-05 | Add, edit, search, deactivate, reject incomplete data |
| Attendance Management | AT-01 to AT-05 | Record, time in/out, late/absent, overtime, view by employee or period |
| Payroll Processing | PAY-01 to PAY-07 | Basic salary, overtime, allowances, deductions, net salary, multiple employees, invalid input |
| Payslip Generation | PS-01 to PS-05 | Generate, check contents, view old payslip, printout, no-record message |
| History and Reports | RP-01 to RP-05 | Employee history, payroll report, attendance report, match against stored records, output |
| Authentication and Authorization | AU-01 to AU-05 | Valid login, wrong login, logout, blocked features, role-based access |

Each case records the actual result and Pass or Fail. A failed case is fixed and **repeated**. The system is functionally acceptable when major features meet requirements and found errors are addressed.

### 11.3 User evaluation
- **Testers:** 1 to 5 students and 1 to 2 IT experts. They receive a short guide and ready-made command scripts, because there is no screen to click.
- **Procedure:** orient users → users run the test commands → users answer the questionnaire → record bugs and suggestions, then fix.
- **Criteria:** Functionality, Reliability, Usability (message clarity, see Section 4 item 13), Efficiency, Security.
- **Scale:** 5 = Excellent down to 1 = Poor.
- **Analysis:** weighted mean per criterion, interpreted with the rating scale. The documents give no interpretation ranges, so define them **(confirm)**. A common 5-point split is 4.21–5.00 Excellent, 3.41–4.20 Good, 2.61–3.40 Fair, 1.81–2.60 Poor, 1.00–1.80 Very Poor.

**Analogy:** Unit tests inspect each brick, contract tests confirm every replacement brick matches the standard size, integration tests check that the wall holds, and UAT lets the future residents walk through the house.

---

## 12. Environment and requirements

| Component | Minimum | Recommended |
|---|---|---|
| Development computer | Core i3 / Ryzen 3, 4 GB RAM, 128 GB storage | Core i5 / Ryzen 5, 8 GB RAM, 256 GB SSD |
| Server | Dual core 2.0 GHz, 4 GB RAM, 100 GB | Quad core 2.5 GHz, 8 GB RAM, 250 GB SSD |
| Client computer | Any ordinary computer with a terminal, 4 GB RAM | 8 GB RAM |
| Peripherals | Backup drive, UPS, router/modem. A printer is only needed to print console output | — |

**Software:** Windows 10/11, PHP command line, SQLite, a terminal (Windows Terminal or PowerShell), and a PHP test tool.

**Frontend scope:** HTML, CSS, JavaScript, and browser screens are not implemented by this plan. See Section 15 for the request/response contract that a future frontend can use with the existing HTTP API.

**Note:** SQLite keeps everything in one file, which is simple and enough for a small organization. If many users will write at the same moment, plan a move to a server database later. Because storage sits behind contracts, that move changes only the storage pieces.

---

## 13. Risks

| Risk | Effect | Prevention |
|---|---|---|
| Rules grow into one giant component | Hard to change, hidden bugs | Single-responsibility check at each sprint end |
| A "quick fix" bypasses a contract | Rules tied to SQLite or the console | Review rule: no rule or use case may mention storage or output tools |
| Payroll rules not fixed early | Rework in the biggest sprint | Finish Section 7 in Sprint 0 |
| Out-of-date contribution tables | Wrong deductions | Store them as editable data and re-check before the demo |
| Hard-deleting employees | Broken payslip history | Deactivate only |
| Roles added late | Rework across every module | Role check from Sprint 2 |
| Rounding differences | Net pay off by cents | Round each PHP component before summing gross and net pay |
| Data loss | Lost payroll history | Scheduled backups plus one tested restore |
| Console only makes evaluation harder | Testers cannot judge the system | Command scripts, a short guide, and a written command reference |
| Scope creep (HTTP, CSV, PDF, bank files, BIR forms, notifications) | Missed deadline | Keep as future work, build only after Sprint 9 passes |

---

## 14. Next steps

1. Review Section 4 as a team and record each decision.
2. Update the paper's software list, hardware list, and flowchart wording to match the backend-only console release (Section 4 items 9 and 10).
3. Fix the payroll rules, money handling, and rounding in Section 7.
4. Start Sprint 1: finalize the ERD with the eighth table, draw the DFD, and list the contracts and commands.
5. Add dates to the sprint table once the deadline is known.

---

## 15. Frontend integration plan: JSON contract for the HTTP API

This section is an implementation guide for a frontend that will consume the existing API. It describes the JSON request bodies, query parameters, session handling, and end-to-end user flows. It does not prescribe page designs or add frontend code.

### 15.1 Shared request and response rules

- Send JSON on requests with a body using `Content-Type: application/json` and `Accept: application/json`.
- Send the login session cookie with every authenticated request. For browser `fetch`, use `credentials: 'include'`; do not store or invent a bearer token. The API authenticates with a PHP session cookie.
- GET requests use URL query parameters and have no JSON body. `/logout` does not require a JSON body.
- Send dates as `YYYY-MM-DD`, times as `HH:MM` in 24-hour time, IDs as numbers, and rates/money as PHP-denominated numbers (not centavos).
- The server responds with the same envelope for success and errors:

```json
{
  "status": "success",
  "message": "Human-readable result.",
  "data": {},
  "errors": [],
  "meta": {
    "time": "2026-11-30T12:00:00+08:00"
  }
}
```

- Treat both the HTTP status and `status` field as authoritative. Expected error statuses include `401` / `not-authenticated`, `403` / `not-permitted`, `404` / `not-found`, and `422` / `error`. Display `message`; when `errors` contains field names, connect them to the corresponding form controls.
- The frontend should not assume a successful response has non-empty results. Collection endpoints return arrays inside `data`, which may be empty.

Recommended request helper:

```js
async function apiRequest(path, { method = "GET", body } = {}) {
  const response = await fetch(`/api${path}`, {
    method,
    credentials: "include",
    headers: {
      Accept: "application/json",
      ...(body === undefined ? {} : { "Content-Type": "application/json" })
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) })
  });
  const result = await response.json();
  if (!response.ok || result.status !== "success") {
    const error = new Error(result.message || "API request failed.");
    error.httpStatus = response.status;
    error.payload = result;
    throw error;
  }
  return result;
}
```

The `/api` prefix above is illustrative: configure the frontend base URL to match the deployed web-server routing. If frontend and API are on different origins, the server must explicitly allow that origin and credentials; do not use wildcard CORS with cookies.

### 15.2 Endpoint request bodies

Omit bodies on GET endpoints. For each POST below, send the shown object as the JSON body.

#### Authentication

| Method and endpoint | JSON body | Expected use |
|---|---|---|
| `POST /login` | `{"email":"root@admin.com","password":"admin1234"}` | Establish the PHP session; retain the session cookie through browser credentials. |
| `POST /logout` | No body | End the current session. |
| `GET /whoami` | No body; session cookie required | Restore the signed-in state after page load and obtain the current role. |

#### Users (administrator only)

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `GET /users` | No body | List accounts, including employee foreign-key links. |
| `GET /users/unlinked-employees` | No body | List employee records available for linking to an existing employee login. |
| `POST /users` | `{"employee_number":"EMP-021","password":"ChangeMe123!","role":"employee"}` | Create an employee login using its required EMP number; the API stores the matching `employees.id` in `users.employee_id`. Other roles use `email` instead. Password must be 12–72 characters. |
| `POST /users/link-employee` | `{"user_id":12,"employee_number":"EMP-021"}` | Link an existing employee login to an unlinked employee record. Admin only. |
| `POST /users/status` | `{"user_id":12,"status":"inactive"}` | Activate or deactivate an account; status is `active` or `inactive`. |

#### Employees

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `GET /employees?search=Alex` | Optional URL-encoded `search`; no body | Search/list employees. |
| `POST /employees` | See create example below | Create an employee. Admin or HR. Money fields are in PHP. |
| `POST /employees/status` | `{"employee_id":21,"employment_status":"inactive"}` | Set `employment_status` to `active`, `inactive`, or `terminated`. |

Employee create example (only the first four fields are required by the API; remaining fields are optional):

```json
{
  "employee_number": "EMP-021",
  "first_name": "Alex",
  "middle_name": null,
  "last_name": "Santos",
  "hire_date": "2026-01-15",
  "pay_type": "monthly",
  "base_rate": 25000.00,
  "allowance": 1500.00,
  "email": "alex@example.test",
  "phone": "09171234567",
  "sex": "unspecified",
  "birthday": null,
  "civil_status": "single",
  "department_id": null,
  "position_id": null
}
```

`pay_type` is `hourly`, `daily`, or `monthly`. `base_rate` and `allowance` must be numeric and non-negative. `POST /employees/update` updates an employee; Admin and HR may use it, but only Admin may change an existing employee's email.

#### Attendance

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `POST /attendance` | See attendance example below | Record or correct attendance. Admin or HR. |
| `GET /attendance?employee_id=21` | Optional numeric `employee_id`; no body | List all attendance or filter by employee. |

```json
{
  "employee_id": 21,
  "attendance_date": "2026-12-24",
  "time_in": "22:00",
  "time_out": "06:00",
  "scheduled_start": "22:00",
  "unpaid_break_minutes": 0,
  "unpaid_break_start": null,
  "unpaid_break_end": null,
  "is_rest_day": false
}
```

When an unpaid break has a known interval, send both `unpaid_break_start` and `unpaid_break_end`, for example `"02:00"` and `"03:00"` on an overnight shift; the API stores the actual date-adjusted timestamps and payroll excludes those minutes. If no interval is provided, `unpaid_break_minutes` is used as the duration. Both `time_in` and `time_out` are required for worked attendance; a missing time results in an absent record. A `time_out` earlier than `time_in` is interpreted as the next day.

#### Payroll periods and processing lifecycle

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `POST /payroll/periods` | `{"name":"December 2026 weekly 4","period_type":"weekly","start_date":"2026-12-21","end_date":"2026-12-27"}` | Create a period. `period_type`: `weekly`, `semimonthly`, or `monthly`. Admin or Accountant. |
| `GET /payroll/periods` | No body | List periods and lifecycle statuses for staff; employees receive only periods with their own saved payslip. |
| `POST /payroll/periods/delete` | `{"period_id":8}` | Delete an eligible period. Admin or Accountant. |
| `POST /payroll/process` | `{"period_id":8}` | Calculate and save payroll for active employees. Admin or Accountant. A released period cannot be reprocessed. |
| `POST /payroll/reprocess` | `{"period_id":8}` | Recalculate a processed period. Admin or Accountant; released periods remain locked. |
| `GET /payroll/register?period_id=8` | Required numeric `period_id`; no body | Read the saved payroll register. Admin or Accountant. |
| `POST /payroll/approve` | `{"period_id":8}` | Transition a pending period to approved. Admin or Accountant. |
| `POST /payroll/release` | `{"period_id":8}` | Transition an approved period to released and lock it from reprocessing. Admin or Accountant. |

Expected workflow order is create period → process → review register → approve → release. The API enforces the approve/release transitions; reflect the current status in the UI and show server errors when a transition is not allowed.

#### Payslip

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `GET /payslip?period_id=8` | Required numeric `period_id`; `employee_id` is optional | Read a saved payslip. Employees omit `employee_id` and receive their own record; if supplied, it must match their linked employee. Admin and Accountant may request a specific employee. |

#### Reports and audit

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `GET /reports/remittance?period_id=8` | Required numeric `period_id`; no body | Statutory deduction totals for a period. Admin or Accountant. |
| `GET /reports/attendance?start_date=2026-12-01&end_date=2026-12-31` | Supply both date query parameters or omit both; no body | Attendance summary and matching employee-level detail rows. Admin, HR, Manager, or Accountant. Omit both dates to request all dates. |
| `GET /reports/department-cost?period_id=8` | Required numeric `period_id`; no body | Gross/net cost grouped by department. Admin or Accountant. |
| `GET /audit` | No body | Latest audit entries. Admin only. |

#### Holiday calendar

| Method and endpoint | JSON body / query | Expected use |
|---|---|---|
| `GET /holidays` | No body | List configured holidays. Admin, HR, or accountant. |
| `POST /holidays` | See example below | Add a holiday. Admin or Accountant; a date can be configured once. |

```json
{
  "name": "Christmas Day",
  "holiday_date": "2026-12-25",
  "holiday_type": "regular",
  "multiplier": 2.0
}
```

Allowed `holiday_type` values and default multipliers: `regular` (2.0), `special_non_working` (1.3), `special_working` (1.0), `double_regular` (3.0), and `double_special_non_working` (1.5). `multiplier` is optional; when supplied, send a non-negative number. The multiplier can be configured per date.

### 15.3 End-to-end frontend flows

1. **Sign in and role-gate navigation:** submit `POST /login`; on success call `GET /whoami` (or use the returned login identity) and show only features permitted for that role. On refresh, call `/whoami`; on `401`, return to sign-in.
2. **Maintain an employee:** load `GET /employees`, optionally with `search`; submit `POST /employees`; use the returned `data.id` where available. To deactivate, submit `POST /employees/status`.
3. **Record attendance:** choose an employee, submit `POST /attendance`, then refresh `GET /attendance?employee_id=...`. For overnight work, send actual shift times, scheduled start, and the exact unpaid break interval if known.
4. **Process payroll:** load/create a period, submit `POST /payroll/process`, fetch `/payroll/register?period_id=...`, let authorized staff review the saved amounts, and submit approve then release as separate actions.
5. **View a payslip or report:** use the period picker and report filters. Employees select from periods containing their own saved payslips; the server remains the final authorization check.
6. **Manage holidays:** Admin and Accountant can create annual holidays via `POST /holidays`; Admin, HR, and Accountant can update or delete existing holidays before processing the affected payroll period.
7. **Sign out:** submit `POST /logout`, then clear frontend-only state and navigate to sign-in.

### 15.4 Integration milestones and acceptance checks

1. Build one shared API client with a configurable base URL, JSON serialization, cookie credentials, and consistent error parsing.
2. Add login/session restoration and role-aware route/navigation guards. Guards improve UX but do not replace backend authorization.
3. Implement data-entry flows in dependency order: employees → attendance/holidays → periods/payroll → payslips/reports.
4. For each endpoint, test valid input, missing/invalid fields, unauthenticated access, wrong-role access, empty list/no record, and network/server failure.
5. Verify the browser sends `base_rate`, `allowance`, deductions, and payroll amounts as PHP values and does not divide/multiply by 100.
6. End-to-end acceptance: login as authorized role, create employee and attendance, configure a holiday, create/process/review/approve/release a period, verify payslip and report values, then confirm an employee can access only their own payslip and logout invalidates access.

The API currently has no employee update route, no holiday update/delete route, and no refresh-token endpoint. The frontend plan should not assume these operations exist; request backend endpoints before designing those flows.
