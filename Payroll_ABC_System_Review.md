# Payroll ABC --- System Review

**Review basis:** Uploaded `payroll-websys.zip` and the inspection
findings discussed in the review.\
**Scope:** Architecture, implementation observations, payroll business
logic, Philippine statutory considerations, security, and
recommendations.\
**Change policy:** No project files or database records were modified
during the review.

> **Important limitation:** This is a technical review, not a legal
> opinion or certification of compliance. Philippine payroll rules
> depend on employee classification, work location, industry, wage
> order, employment arrangement, and the facts of each case. Verify
> rates and rules against current official issuances before
> implementation or payroll release.

## 1. Executive assessment

The project has a useful foundation: controllers, services and
repositories are separated; SQL uses prepared statements; database
constraints and migrations are present; password hashing and
session-based authentication are implemented; role checks, transactions,
audit logging and some automated business-rule tests exist.

However, passing CRUD tests does not establish that payroll is legally
or financially correct. The areas requiring the most attention are
statutory contributions, holiday and overtime combinations, night shift
differential, attendance deductions, payroll lifecycle controls,
historical data integrity, and session revocation.

### High-priority findings

  -----------------------------------------------------------------------
  Area                    Finding                 Priority
  ----------------------- ----------------------- -----------------------
  Payroll calculations    Overtime, holiday       Critical
                          premiums, statutory     
                          deductions and          
                          withholding tax need    
                          expanded validation     

  Payroll lifecycle       Approval may be         Critical
                          possible before payroll 
                          processing; released    
                          payroll deletion needs  
                          protection              

  Authentication          No request rate         High
                          limiter; deactivated    
                          users may retain an     
                          existing session        

  Attendance              Overnight shifts,       High
                          missing attendance and  
                          payroll-period          
                          boundaries need         
                          validation              

  Historical integrity    Current attendance-type High
                          settings and current    
                          compensation can affect 
                          historical calculations 

  Database protection     SQLite database is      High
                          tracked in Git and must 
                          not be publicly served  

  CSRF                    No explicit CSRF-token  High
                          validation was          
                          identified              

  Payroll periods         Identical ranges are    High
                          constrained, but        
                          overlapping periods     
                          need validation         
  -----------------------------------------------------------------------

## 2. Technical review findings

### 2.1 Authentication and sessions

Observed implementation strengths: - Password hashing is used. - Session
ID regeneration is performed on login. - An inactivity timeout of 1,800
seconds is configured. - Role information is stored in the session.

Concerns: - Existing sessions may remain usable after a user is
deactivated because the session check does not consistently re-check
active account status in the database. - Password changes do not appear
to revoke every other active session. - No dedicated login-attempt rate
limiter was identified. - Explicit CSRF validation was not identified.

Recommended controls: - Re-check account status and authorization on
protected requests, or use a revocable session/version mechanism. -
Revoke other sessions after password changes and account deactivation. -
Apply account- and IP-aware throttling, generic authentication errors
and monitoring. - Use CSRF tokens for state-changing requests, with
appropriate Origin/Referer validation and secure cookie settings.

### 2.2 Employee and organizational records

Employee CRUD, department and position management are present. Unique
identifiers and foreign-key relationships should be tested at both
application and database levels.

Important gaps to resolve: - Ensure employee numbers and email
uniqueness rules are consistently enforced, including case normalization
where applicable. - Preserve historical compensation with effective
dates so a salary update does not change the basis of a prior payroll. -
Validate employment start and end dates against payroll periods. - Do
not remove employees with unpaid earned wages from historical payroll
processing merely because their current status is inactive or
terminated. - Preserve historical organizational and attendance
classifications when configuration changes.

### 2.3 Attendance

The attendance implementation supports time records and attendance
classifications. The following scenarios need particular scrutiny: -
Overnight shifts crossing midnight. - Breaks outside the shift or
incomplete break data. - Duplicate attendance on the same
employee/date. - Missing attendance records. - Late arrival and
undertime calculations for different pay types. - Attendance changes
after payroll processing. - Shifts that cross payroll-period boundaries.

The system should distinguish a missing record from a confirmed absence.
Corrections should be authorized and auditable rather than silently
overwriting a record.

### 2.4 Payroll lifecycle

The lifecycle should enforce a clear state transition:

1.  Create period.
2.  Validate attendance and employee eligibility.
3.  Process payroll.
4.  Review and approve payroll.
5.  Release payroll.
6.  Preserve the released result and its audit history.

Findings requiring attention: - Approval should require a successfully
processed payroll. - Release should require approval. - Released payroll
should not be recalculated or deleted through ordinary administrative
workflows. - Overlapping payroll periods should be prevented unless a
defined business rule expressly permits them. - Reprocessing should be
limited to eligible states and should produce an audit trail.

### 2.5 Payroll calculations

The calculator must be validated against independently calculated
expected results. In particular, test: - Ordinary-day overtime. -
Rest-day overtime. - Special non-working holiday work and overtime. -
Regular holiday work and overtime. - Holiday falling on a rest day. -
Night shift differential combined with overtime and holiday premiums. -
Late, undertime and absence deductions. - Daily-, hourly- and
monthly-paid employees. - Paid and unpaid leave. - Employees hired or
terminated within a payroll period. - Rounding at line-item and total
levels.

A single overtime multiplier must not be applied to every day
classification. The applicable premium depends on the day and
circumstances.

### 2.6 Statutory contributions and tax

The reviewed configuration and calculation approach require verification
against current official schedules.

**SSS:** Validate employee and employer shares against the applicable
contribution schedule and Monthly Salary Credit brackets. A flat
percentage alone is insufficient if it does not implement the schedule.

**PhilHealth:** Validate the applicable premium rate, floor, ceiling and
employee/employer split for the relevant period.

**Pag-IBIG:** Validate the compensation base and contribution cap
separately from the deduction amount. The bundled database was reported
to contain a monthly cap value of ₱15,000, while a migration sets ₱200.
The calculation semantics and migration/database discrepancy require
investigation. Under the referenced schedule, the usual maximum employee
contribution is ₱200 when the maximum compensation base is ₱10,000.

**Withholding tax:** The reviewed implementation annualizes
current-period compensation. It needs validation for cumulative
year-to-date withholding, taxable/non-taxable compensation,
minimum-wage-earner treatment, 13th-month and other-benefit exclusions,
and year-end adjustment.

**13th-month pay:** No implemented calculation was identified in the
reviewed project. Decide whether it is within the system scope. For
covered employees, the general calculation is total basic salary earned
during the calendar year divided by 12, subject to applicable rules.

**Wage deductions:** A deduction configured by an administrator is not
automatically lawful. Require a valid legal or contractual basis and
appropriate employee authorization where required.

### 2.7 Minimum wage and employee classification

The project needs sufficient information to determine the applicable
wage standard, including work location, sector, employee classification
and effective date. A single hard-coded minimum wage is not appropriate
for all Philippine employees.

Do not treat a configured minimum as universally applicable. Verify the
current regional wage order and coverage before enforcing a minimum-wage
validation rule.

## 3. Security review

The following controls should be implemented or verified:

  -----------------------------------------------------------------------
  Control                             Recommendation
  ----------------------------------- -----------------------------------
  Login throttling                    Apply account- and IP-aware rate
                                      limits; return appropriate
                                      throttling responses

  Payroll/report throttling           Limit expensive operations to
                                      reduce abuse and resource
                                      exhaustion

  CSRF                                Use CSRF tokens for state-changing
                                      authenticated requests

  Session revocation                  Invalidate sessions on
                                      deactivation, password reset and
                                      privilege changes

  Authorization                       Enforce permissions on every API
                                      route, not only in the frontend

  IDOR                                Verify the authenticated user's
                                      access to each employee, payslip
                                      and payroll period

  SQL injection                       Use prepared statements and
                                      validate all input types and ranges

  XSS                                 Contextually escape output; avoid
                                      inserting untrusted strings as HTML

  Cookies                             Use Secure, HttpOnly and
                                      appropriate SameSite attributes in
                                      production

  HTTPS                               Require HTTPS in production and
                                      configure HSTS

  CORS                                Allow only explicitly approved
                                      production origins

  Database                            Keep SQLite outside the public
                                      document root and restrict
                                      filesystem permissions

  Git                                 Exclude databases, secrets, logs
                                      and runtime files; review
                                      repository history before sharing

  Error handling                      Do not expose SQL, stack traces,
                                      filesystem paths or secrets to
                                      clients

  Concurrency                         Use transactions and state checks
                                      to prevent duplicate or
                                      inconsistent payroll processing

  Backups                             Test backup restoration and protect
                                      backup files as confidential
                                      payroll data
  -----------------------------------------------------------------------

A suggested initial login test policy is five failed attempts per
account within 15 minutes followed by temporary throttling, with
additional IP-based protection. This is a proposed security control, not
a Philippine statutory requirement. Tune it to avoid easy
denial-of-service against legitimate users.

## 4. Review execution notes

The prior inspection reported: - 70 PHP files passed syntax checks. - 20
JavaScript files passed syntax checks. - Existing attendance and payroll
calculation unit tests passed. - The complete test suite could not be
verified because the PHP execution environment lacked the PDO SQLite
driver for SQLite-dependent service tests. - Live API integration tests
were not completed.

These results do not establish that every feature works in a deployed
environment. Run the manual test plan in the companion DOCX using an
isolated test database.

## 5. Recommended implementation order

### Priority 1 --- Payroll correctness

-   Verify statutory contribution schedules and employer shares.
-   Correct and test overtime premiums for each day classification.
-   Test night shift differential combinations.
-   Validate holiday pay eligibility and rates.
-   Validate late, undertime and absence deductions.
-   Verify withholding tax against BIR guidance.
-   Decide and implement 13th-month pay if in scope.
-   Resolve the Pag-IBIG configuration discrepancy.

### Priority 2 --- Payroll lifecycle and historical integrity

-   Require processing before approval.
-   Require approval before release.
-   Protect released payroll from ordinary deletion and recalculation.
-   Prevent overlapping periods.
-   Handle hire and termination dates correctly.
-   Preserve compensation and attendance classification history.

### Priority 3 --- Security

-   Implement rate limiting and CSRF protection.
-   Revoke sessions after deactivation and password changes.
-   Protect the SQLite database and Git repository.
-   Enforce server-side authorization on every endpoint.
-   Verify HTTPS, cookie attributes, CORS and security headers.

### Priority 4 --- Feature and regression testing

-   Execute the companion manual test cases.
-   Record actual results and evidence.
-   Retest every failed case after a change.
-   Run end-to-end payroll reconciliation using independently calculated
    expected values.

## 6. Philippine legal and official reference links

Use current official issuances and schedules applicable to the payroll
period being processed. The references below are starting points and
should be checked for newer circulars, wage orders or amendments.

-   [DOLE --- Labor Code, Book
    III](https://dole.gov.ph/book-3-conditions-of-%20employment/)
-   [NWPC --- Workers' Statutory Monetary Benefits
    Handbook](https://nwpc.dole.gov.ph/wp-content/uploads/2024/11/Workers-Statutory-Monetary-Benefits-Handbook-2024-Edition.pdf)
-   [SSS --- Contributions](https://www.sss.gov.ph/pay-contribution)
-   [PhilHealth](https://www.philhealth.gov.ph/)
-   [Pag-IBIG ---
    Circulars](https://www.pagibigfund.gov.ph/about_publication_circulars_memberservices.html)
-   [BIR --- Withholding Tax
    Calculator](https://web-services.bir.gov.ph/tax_calculator/wt_calculator.html)
-   [BIR --- RR 11-2018, Annex
    E](https://bir-cdn.bir.gov.ph/local/pdf/Annex%20E%20RR%2011-2018.pdf)
-   [NWPC --- Regional Minimum Wage Rates](https://nwpc.dole.gov.ph/)

------------------------------------------------------------------------

**Conclusion:** The project has a useful technical foundation, but it
should not be treated as production-ready until statutory payroll
calculations, payroll lifecycle controls, historical integrity and
security controls have been verified. Use the separate manual test
document as the acceptance checklist.
