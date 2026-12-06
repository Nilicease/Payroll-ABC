(() => {
    "use strict";

    const ui = window.PayrollOperationsUI;
    const payrollManagers = ["admin", "accountant"];

    async function initPayroll(user) {
        const periodRows = document.getElementById("periodRows");
        const periodForm = document.getElementById("periodForm");
        const registerSelect = document.getElementById("registerPeriod");
        const registerForm = document.getElementById("registerForm");
        const detailDialog = document.getElementById("registerDetailDialog");
        const detailContent = document.getElementById("registerDetailContent");
        const exportButton = document.getElementById("exportPayrollRegister");
        const canManage = payrollManagers.includes(user.role);
        let periods = [];
        let registerRecords = [];

        function showPayrollDetail(record) {
            detailContent.replaceChildren();
            const name = document.createElement("p");
            name.className = "modal-copy";
            name.textContent = `${record.employee_number} · ${ui.employeeName(record)}`;
            detailContent.append(name);

            const earnings = [
                ["Basic pay", record.basic_pay_php],
                ["Overtime pay", record.overtime_pay_php],
                ["Allowance", record.allowance_php],
                ["Holiday premium", record.holiday_premium_php],
                ["Night-shift premium", record.night_shift_differential_php],
                ["Rest-day premium", record.rest_day_premium_php],
                ["Gross pay", record.gross_pay_php],
                ["Total deductions", record.total_deductions_php],
                ["Net pay", record.net_pay_php],
            ];
            const list = document.createElement("dl");
            list.className = "payroll-detail-list";
            earnings.forEach(([label, amount]) => {
                const term = document.createElement("dt");
                const value = document.createElement("dd");
                term.textContent = label;
                value.textContent = ui.currency(amount);
                list.append(term, value);
            });
            detailContent.append(list);

            const heading = document.createElement("h3");
            heading.textContent = "Deduction breakdown";
            detailContent.append(heading);
            const table = document.createElement("table");
            table.className = "data-table";
            const body = document.createElement("tbody");
            const deductions = record.deductions || [];
            if (deductions.length === 0) {
                const row = document.createElement("tr");
                const cell = document.createElement("td");
                cell.colSpan = 2;
                cell.className = "empty-state";
                cell.textContent = "No deductions were recorded.";
                row.append(cell);
                body.append(row);
            } else {
                deductions.forEach((deduction) => {
                    const row = document.createElement("tr");
                    const title = document.createElement("td");
                    const amount = document.createElement("td");
                    title.textContent = deduction.name || deduction.code;
                    amount.textContent = ui.currency(deduction.amount_php);
                    row.append(title, amount);
                    body.append(row);
                });
            }
            table.append(body);
            detailContent.append(table);
            document.getElementById("registerDetailTitle").textContent = `Payroll · ${record.status}`;
            detailDialog.showModal();
            if (window.lucide) window.lucide.createIcons();
        }

        async function loadPeriods() {
            const visibleColumns = canManage ? 5 : 4;
            ui.renderLoadingRows(periodRows, visibleColumns);
            let result;
            try {
                result = await PayrollApi.payroll.listPeriods();
            } catch (error) {
                ui.renderRows(periodRows, [], "Payroll periods couldn't be loaded.", visibleColumns);
                if (registerSelect) {
                    registerSelect.replaceChildren(ui.option("", "Payroll periods couldn't be loaded"));
                }
                throw error;
            }
            periods = result.periods || [];
            ui.renderRows(periodRows, periods.map((period) => {
                const values = [
                    period.name,
                    `${period.start_date} - ${period.end_date}`,
                    period.period_type,
                    period.status,
                ];
                if (canManage) {
                    const actions = document.createElement("div");
                    actions.className = "table-actions";
                    if (period.status === "Pending") {
                        actions.append(ui.actionButton(
                            "Process payroll",
                            "btn-secondary btn-small",
                            (button) => runPeriodAction(period.id, "process", button)
                        ));
                    } else if (period.status === "Processed") {
                        actions.append(
                            ui.actionButton(
                                "Reprocess",
                                "btn-secondary btn-small",
                                (button) => runPeriodAction(period.id, "reprocess", button)
                            ),
                            ui.actionButton(
                                "Approve",
                                "btn-primary btn-small",
                                (button) => runPeriodAction(period.id, "approve", button)
                            )
                        );
                    } else if (period.status === "Approved") {
                        actions.append(ui.actionButton(
                            "Release",
                            "btn-primary btn-small",
                            (button) => runPeriodAction(period.id, "release", button)
                        ));
                    }
                    actions.append(ui.actionButton(
                        "Delete",
                        "btn-danger btn-small",
                        (button) => runPeriodDelete(period, button)
                    ));
                    if (actions.childElementCount === 0) actions.textContent = "—";
                    values.push(actions);
                }
                return values;
            }), "No payroll periods are configured.", visibleColumns);

            if (registerSelect) {
                const selected = registerSelect.value;
                registerSelect.replaceChildren(ui.option("", "Select a period"));
                periods.forEach((period) => {
                    registerSelect.append(ui.option(period.id, `${period.name} - ${period.status}`));
                });
                if (periods.some((period) => String(period.id) === selected)) {
                    registerSelect.value = selected;
                }
            }
        }

        async function runPeriodAction(periodId, action, button) {
            const messages = {
                process: "Process payroll now? This recalculates saved payroll records.",
                reprocess: "Reprocess this payroll using the latest attendance, holiday, and payroll settings? Approved and released payroll cannot be reprocessed.",
                approve: "Approve this payroll period?",
                release: "Release this payroll? Employees will be able to view their payslips.",
            };
            const confirmed = await PayrollSession.confirm(messages[action], {
                title: `${action[0].toUpperCase()}${action.slice(1)} payroll`,
                confirmLabel: action === "process" ? "Process" : action[0].toUpperCase() + action.slice(1),
            });
            if (!confirmed) return;
            button.disabled = true;
            ui.clearError("periodListError");
            try {
                const endpoint = action === "reprocess" ? "reprocess" : action;
                const response = await PayrollApi.payroll[endpoint](Number(periodId));
                const message = action === "process" || action === "reprocess"
                    ? `Payroll ${action === "reprocess" ? "reprocessed" : "processed"} for ${response.employee_count} employees.`
                    : `Payroll ${action === "approve" ? "approved" : "released"}.`;
                PayrollSession.showNotice(message, "success");
                await loadPeriods();
            } catch (error) {
                ui.error("periodListError", error);
            } finally {
                button.disabled = false;
            }
        }

        async function runPeriodDelete(period, button) {
            const recordCount = Number(period.record_count) || 0;
            const message = recordCount > 0
                ? `Delete ${period.name} and its ${recordCount} saved payroll record${recordCount === 1 ? "" : "s"}? Related payslips will also be removed. This can't be undone.`
                : `Delete the empty payroll period ${period.name}?`;
            const confirmed = await PayrollSession.confirm(message, {
                title: "Delete payroll period",
                confirmLabel: "Delete period",
                danger: true,
            });
            if (!confirmed) return;
            button.disabled = true;
            ui.clearError("periodListError");
            try {
                const result = await PayrollApi.payroll.deletePeriod(Number(period.id));
                PayrollSession.showNotice(
                    result.payroll_records_removed > 0
                        ? "Payroll period and saved records deleted."
                        : "Payroll period deleted.",
                    "success"
                );
                await loadPeriods();
            } catch (error) {
                ui.error("periodListError", error);
            } finally {
                button.disabled = false;
            }
        }

        if (periodForm) {
            periodForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                ui.clearError("periodError");
                const values = Object.fromEntries(new FormData(periodForm).entries());
                if (values.end_date < values.start_date) {
                    ui.error("periodError", new Error("End date must be on or after the start date."));
                    return;
                }
                const submit = periodForm.querySelector('button[type="submit"]');
                submit.disabled = true;
                try {
                    await PayrollApi.payroll.createPeriod(values);
                    PayrollSession.showNotice("Payroll period created.", "success");
                    periodForm.reset();
                    await loadPeriods();
                } catch (error) {
                    ui.error("periodError", error);
                } finally {
                    submit.disabled = false;
                }
            });
        }

        if (registerForm) {
            registerSelect.addEventListener("change", () => {
                registerRecords = [];
                exportButton.disabled = true;
            });
            registerForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                const body = document.getElementById("registerRows");
                ui.clearError("periodListError");
                registerRecords = [];
                exportButton.disabled = true;
                ui.renderLoadingRows(body, 5);
                try {
                    const result = await PayrollApi.payroll.register(Number(registerSelect.value));
                    const records = result.records || [];
                    registerRecords = records;
                    exportButton.disabled = records.length === 0;
                    ui.renderRows(body, records.map((record) => {
                        const employee = document.createElement("button");
                        employee.type = "button";
                        employee.className = "table-link";
                        employee.textContent = `${record.employee_number} - ${ui.employeeName(record)}`;
                        employee.addEventListener("click", () => showPayrollDetail(record));
                        return [
                            employee,
                            ui.currency(record.gross_pay_php),
                            ui.currency(record.total_deductions_php),
                            ui.currency(record.net_pay_php),
                            record.status,
                        ];
                    }), "No payroll records exist for this period yet.", 5);
                } catch (error) {
                    ui.error("periodListError", error);
                }
            });

            exportButton.addEventListener("click", () => {
                if (registerRecords.length === 0) return;
                const period = periods.find((item) => String(item.id) === registerSelect.value);
                if (!period) return;

                const deductionLabels = new Map();
                registerRecords.forEach((record) => {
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
                    ["Last name", "last_name"],
                    ["Payroll period", "period_name"],
                    ["Period start", "period_start_date"],
                    ["Period end", "period_end_date"],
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
                const records = registerRecords.map((record) => {
                    const row = {
                        ...record,
                        period_name: period.name,
                        period_start_date: period.start_date,
                        period_end_date: period.end_date,
                    };
                    (record.deductions || []).forEach((deduction) => {
                        row[`deduction_${deduction.code}`] = deduction.amount_php;
                    });
                    return row;
                });
                PayrollCsv.download(
                    `payroll-period-${period.start_date}-to-${period.end_date}.csv`,
                    columns,
                    records
                );
            });
        }

        document.querySelectorAll("[data-close-register-detail]").forEach((button) => {
            button.addEventListener("click", () => detailDialog.close());
        });

        try {
            await loadPeriods();
        } catch (error) {
            ui.error("periodListError", error);
        }
    }

    window.PayrollOperations = window.PayrollOperations || {};
    window.PayrollOperations.initPayroll = initPayroll;
})();
