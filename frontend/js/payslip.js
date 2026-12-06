(() => {
    "use strict";

    const app = document.getElementById("payslipApp");
    const form = document.getElementById("payslipForm");
    const errorMessage = document.getElementById("payslipError");
    const printButton = document.getElementById("printPayslip");
    const resultSection = document.getElementById("payslipResult");
    const bulkResultSection = document.getElementById("bulkPayslipResults");
    const loadingSection = document.getElementById("payslipLoading");
    const exportButton = document.getElementById("exportPayslips");
    const employeeSelectField = document.getElementById("employeeSelectField");
    const periodSelectField = document.getElementById("periodSelectField");
    const employeeSelect = document.getElementById("employeeSelect");
    const periodSelect = document.getElementById("periodSelect");
    const employeeHint = document.getElementById("employeeHint");
    let currentUser = null;
    let exportRecords = [];

    function formatPeso(value) {
        return Number(value || 0).toLocaleString("en-PH", {
            style: "currency",
            currency: "PHP",
        });
    }

    function addOption(select, value, label) {
        const option = new Option(label, value);
        select.add(option);
    }

    function renderRows(container, rows, emptyMessage) {
        container.replaceChildren();
        if (rows.length === 0) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");
            cell.colSpan = 2;
            cell.className = "empty-state";
            cell.textContent = emptyMessage;
            row.appendChild(cell);
            container.appendChild(row);
            return;
        }

        rows.forEach(([label, amount]) => {
            const row = document.createElement("tr");
            const nameCell = document.createElement("td");
            const amountCell = document.createElement("td");
            nameCell.textContent = label;
            amountCell.textContent = formatPeso(amount);
            row.append(nameCell, amountCell);
            container.appendChild(row);
        });
    }

    function fillPayslipDocument(documentElement, payslip) {
        const earnings = [
            ["Basic pay", payslip.basic_pay_php],
            ["Overtime pay", payslip.overtime_pay_php],
            ["Allowance", payslip.allowance_php],
            ["Holiday premium", payslip.holiday_premium_php],
            ["Night shift differential", payslip.night_shift_differential_php],
            ["Rest day premium", payslip.rest_day_premium_php],
        ].filter(([, amount]) => Number(amount) !== 0);
        const deductions = (payslip.deductions || []).map((item) => [
            item.name || item.code,
            item.amount_php,
        ]);
        const employeeName = [
            payslip.first_name,
            payslip.middle_name,
            payslip.last_name,
        ].filter(Boolean).join(" ");

        documentElement.querySelector("#slipEmployee").textContent = employeeName || "Employee";
        documentElement.querySelector("#slipEmployeeNumber").textContent = payslip.employee_number || "—";
        documentElement.querySelector("#slipPeriod").textContent =
            `${payslip.name} · ${payslip.start_date} to ${payslip.end_date}`;
        documentElement.querySelector("#slipStatus").textContent = payslip.status || "—";
        const badge = documentElement.querySelector("#recordStatus");
        badge.textContent = payslip.status || "Processed";
        badge.className = `badge ${String(payslip.status).toLowerCase() === "released" ? "badge-success" : "badge-warning"}`;
        renderRows(documentElement.querySelector("#earningsBody"), earnings, "No earnings recorded.");
        renderRows(documentElement.querySelector("#deductionsBody"), deductions, "No deductions recorded.");
    }

    function showPayslip(payslip) {
        fillPayslipDocument(resultSection.querySelector(".payslip-document"), payslip);
        document.getElementById("grossAmount").textContent = formatPeso(payslip.gross_pay_php);
        document.getElementById("deductionAmount").textContent = formatPeso(payslip.total_deductions_php);
        document.getElementById("netAmount").textContent = formatPeso(payslip.net_pay_php);
        resultSection.hidden = false;
        bulkResultSection.hidden = true;
        loadingSection.hidden = true;
        printButton.disabled = false;
        exportRecords = [payslip];
        exportButton.disabled = false;
        PayrollIcons.render(resultSection);
    }

    function showAllPayslips(payslips) {
        bulkResultSection.replaceChildren();
        if (payslips.length === 0) {
            const emptyState = document.createElement("p");
            emptyState.className = "card bulk-payslip-empty";
            emptyState.textContent =
                "No payslips are saved for this period yet. Process payroll first, then try again.";
            bulkResultSection.append(emptyState);
            PayrollPagination.refreshItems(bulkResultSection, ".bulk-payslip-page", { reset: true });
            resultSection.hidden = true;
            bulkResultSection.hidden = false;
            loadingSection.hidden = true;
            printButton.disabled = true;
            exportRecords = [];
            exportButton.disabled = true;
            return;
        }

        const template = resultSection.querySelector(".payslip-document");
        payslips.forEach((payslip) => {
            const page = document.createElement("article");
            page.className = "bulk-payslip-page";
            const documentCopy = template.cloneNode(true);
            fillPayslipDocument(documentCopy, payslip);
            documentCopy.querySelectorAll("[id]").forEach((element) => element.removeAttribute("id"));
            page.append(documentCopy);
            bulkResultSection.append(page);
        });
        PayrollPagination.refreshItems(bulkResultSection, ".bulk-payslip-page", { reset: true });
        resultSection.hidden = true;
        bulkResultSection.hidden = false;
        loadingSection.hidden = true;
        printButton.disabled = false;
        exportRecords = payslips;
        exportButton.disabled = false;
        PayrollIcons.render(bulkResultSection);
    }

    async function populateStaffOptions() {
        employeeSelect.disabled = true;
        periodSelect.disabled = true;
        employeeSelect.replaceChildren(new Option("Loading employees…", ""));
        periodSelect.replaceChildren(new Option("Loading pay periods…", ""));
        const [employeeResult, periodResult] = await Promise.allSettled([
            PayrollApi.employees.list(),
            PayrollApi.payroll.listPeriods(),
        ]);
        let loadError = null;
        if (employeeResult.status === "fulfilled") {
            const employees = employeeResult.value.employees || [];
            employeeSelect.replaceChildren();
            addOption(employeeSelect, "all", "All employees");
            employees.forEach((employee) => {
                const name = [
                    employee.first_name,
                    employee.middle_name,
                    employee.last_name,
                ].filter(Boolean).join(" ");
                addOption(employeeSelect, employee.id, `${name || "Employee"} · ${employee.employee_number}`);
            });
            employeeSelect.disabled = employees.length === 0;
            if (employees.length === 0) {
                employeeSelect.replaceChildren(new Option("No employees available", ""));
            }
        } else {
            employeeSelect.replaceChildren(new Option("Employees couldn't be loaded", ""));
            loadError = employeeResult.reason;
        }

        if (periodResult.status === "fulfilled") {
            const periods = periodResult.value.periods || [];
            periodSelect.replaceChildren(new Option("Select a period", ""));
            periods.forEach((period) => {
                addOption(periodSelect, period.id, `${period.name} · ${period.start_date} to ${period.end_date}`);
            });
            periodSelect.disabled = periods.length === 0;
            if (periods.length === 0) {
                periodSelect.replaceChildren(new Option("No payroll periods available", ""));
            }
        } else {
            periodSelect.replaceChildren(new Option("Pay periods couldn't be loaded", ""));
            periodSelect.disabled = true;
            loadError ||= periodResult.reason;
        }
        if (loadError) throw loadError;
    }

    async function populateEmployeePeriods() {
        periodSelect.disabled = true;
        periodSelect.replaceChildren(new Option("Loading your payroll periods…", ""));
        try {
            const result = await PayrollApi.payroll.listPeriods();
            const periods = result.periods || [];
            periodSelect.replaceChildren(new Option("Select a period", ""));
            periods.forEach((period) => {
                addOption(periodSelect, period.id, `${period.name} · ${period.start_date} to ${period.end_date}`);
            });
            periodSelect.disabled = periods.length === 0;
            if (periods.length === 0) {
                periodSelect.replaceChildren(new Option("No saved payslips available", ""));
            }
        } catch (error) {
            periodSelect.replaceChildren(new Option("Payroll periods couldn't be loaded", ""));
            periodSelect.disabled = true;
            throw error;
        }
    }

    async function initialize() {
        try {
            currentUser = await PayrollSession.requireUser(PayrollSession.payslipRoles);
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
            return;
        }
        PayrollSession.bindLogout();
        employeeSelectField.hidden = currentUser.role === "employee";
        periodSelectField.hidden = false;
        employeeHint.hidden = currentUser.role !== "employee";
        app.hidden = false;
        PayrollIcons.render();
        try {
            if (currentUser.role === "employee") {
                await populateEmployeePeriods();
            } else {
                await populateStaffOptions();
            }
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        errorMessage.hidden = true;
        resultSection.hidden = true;
        bulkResultSection.hidden = true;
        printButton.disabled = true;
        exportButton.disabled = true;
        exportRecords = [];

        const periodId = Number(periodSelect.value);
        const selectedEmployee = currentUser.role === "employee" ? "" : employeeSelect.value;
        const employeeId = Number(selectedEmployee);
        const allEmployees = selectedEmployee === "all";
        if (!periodId) {
            errorMessage.textContent = "Choose a payroll period.";
            errorMessage.hidden = false;
            return;
        }
        if (!allEmployees && currentUser.role !== "employee" && !employeeId) {
            errorMessage.textContent = "Choose an employee, or select all employees.";
            errorMessage.hidden = false;
            return;
        }

        loadingSection.hidden = false;
        try {
            if (allEmployees) {
                const result = await PayrollApi.payslips.getAll(periodId);
                showAllPayslips(result.payslips || []);
            } else {
                const result = await PayrollApi.payslips.get({
                    employeeId: currentUser.role === "employee" ? undefined : employeeId,
                    periodId,
                });
                showPayslip(result.payslip);
            }
        } catch (error) {
            errorMessage.textContent = PayrollSession.handleAuthError(error);
            errorMessage.hidden = false;
        } finally {
            loadingSection.hidden = true;
        }
    });

    form.addEventListener("change", () => {
        exportRecords = [];
        exportButton.disabled = true;
    });

    exportButton.addEventListener("click", () => {
        if (exportRecords.length === 0) return;
        const deductionLabels = new Map();
        exportRecords.forEach((record) => {
            (record.deductions || []).forEach((deduction) => {
                deductionLabels.set(
                    deduction.code,
                    `${deduction.code} - ${deduction.name || deduction.code}`
                );
            });
        });
        const columns = [
            ["Employee number", "employee_number"],
            ["First name", "first_name"],
            ["Middle name", "middle_name"],
            ["Last name", "last_name"],
            ["Payroll period", "name"],
            ["Period start", "start_date"],
            ["Period end", "end_date"],
            ["Status", "status"],
            ["Basic pay (PHP)", "basic_pay_php"],
            ["Overtime pay (PHP)", "overtime_pay_php"],
            ["Allowance (PHP)", "allowance_php"],
            ["Holiday premium (PHP)", "holiday_premium_php"],
            ["Night shift differential (PHP)", "night_shift_differential_php"],
            ["Rest day premium (PHP)", "rest_day_premium_php"],
            ["Gross pay (PHP)", "gross_pay_php"],
            ["Total deductions (PHP)", "total_deductions_php"],
            ["Net pay (PHP)", "net_pay_php"],
            ...[...deductionLabels].map(([code, label]) => [label, `deduction_${code}`]),
        ];
        const records = exportRecords.map((record) => {
            const row = { ...record };
            (record.deductions || []).forEach((deduction) => {
                row[`deduction_${deduction.code}`] = deduction.amount_php;
            });
            return row;
        });
        const period = exportRecords[0];
        PayrollCsv.download(
            `payslips-${period.start_date}-to-${period.end_date}.csv`,
            columns,
            records
        );
    });

    printButton.addEventListener("click", () => window.print());
    initialize();
})();
