(() => {
    "use strict";

    const ui = window.PayrollOperationsUI;

    async function initReports(user) {
        const financialRoles = ["admin", "accountant"];
        const attendanceForm = document.getElementById("attendanceReportForm");
        const exportAttendanceButton = document.getElementById("exportAttendanceReport");
        const financialForm = document.getElementById("financialReportForm");
        const periodSelect = document.getElementById("reportPeriod");
        const exportRemittanceButton = document.getElementById("exportRemittanceReport");
        const exportDepartmentCostButton = document.getElementById("exportDepartmentCostReport");
        let attendanceDetails = null;
        let attendanceReportRange = null;
        let financialReportData = null;
        let availablePeriods = [];

        function exportAttendanceDetails() {
            if (!Array.isArray(attendanceDetails)) return;

            const columns = [
                ["Attendance date", "attendance_date"],
                ["Employee number", "employee_number"],
                ["First name", "first_name"],
                ["Middle name", "middle_name"],
                ["Last name", "last_name"],
                ["Department", "department_name"],
                ["Position", "position_name"],
                ["Work type", "attendance_type_name"],
                ["Status", "status"],
                ["Time in", "time_in"],
                ["Time out", "time_out"],
                ["Unpaid break (minutes)", "unpaid_break_minutes"],
                ["Worked hours", "worked_hours"],
                ["Overtime hours", "overtime_hours"],
                ["Late (minutes)", "tardiness_minutes"],
            ];
            const suffix = attendanceReportRange?.startDate && attendanceReportRange?.endDate
                ? `${attendanceReportRange.startDate}-to-${attendanceReportRange.endDate}`
                : "all-dates";
            PayrollCsv.download(`attendance-details-${suffix}.csv`, columns, attendanceDetails);
        }

        exportAttendanceButton.addEventListener("click", exportAttendanceDetails);

        function resetFinancialReport() {
            financialReportData = null;
            exportRemittanceButton.disabled = true;
            exportDepartmentCostButton.disabled = true;
            ui.renderRows(document.getElementById("remittanceRows"), [], "Run reports for this period.", 3);
            ui.renderRows(document.getElementById("departmentCostRows"), [], "Run reports for this period.", 4);
        }

        periodSelect.addEventListener("change", resetFinancialReport);

        exportRemittanceButton.addEventListener("click", () => {
            if (!financialReportData) return;
            const columns = [
                ["Payroll period", "period_name"],
                ["Period start", "period_start_date"],
                ["Period end", "period_end_date"],
                ["Payroll period ID", "period_id"],
                ["Deduction code", "code"],
                ["Deduction", "name"],
                ["Amount (PHP)", "amount_php"],
            ];
            const records = financialReportData.remittance.map((item) => ({
                ...financialReportData.periodDetails,
                code: item.code,
                name: item.name,
                amount_php: item.amount_php,
            }));
            PayrollCsv.download(
                `payroll-remittance-${financialReportData.periodDetails.period_start_date}-to-${financialReportData.periodDetails.period_end_date}.csv`,
                columns,
                records
            );
        });

        exportDepartmentCostButton.addEventListener("click", () => {
            if (!financialReportData) return;
            const columns = [
                ["Payroll period", "period_name"],
                ["Period start", "period_start_date"],
                ["Period end", "period_end_date"],
                ["Payroll period ID", "period_id"],
                ["Department", "department_name"],
                ["Employee count", "employee_count"],
                ["Gross pay (PHP)", "gross_pay_php"],
                ["Net pay (PHP)", "net_pay_php"],
            ];
            const records = financialReportData.departments.map((item) => ({
                ...financialReportData.periodDetails,
                department_name: item.department_name || "Unassigned",
                employee_count: item.employee_count,
                gross_pay_php: item.gross_pay_php,
                net_pay_php: item.net_pay_php,
            }));
            PayrollCsv.download(
                `department-cost-${financialReportData.periodDetails.period_start_date}-to-${financialReportData.periodDetails.period_end_date}.csv`,
                columns,
                records
            );
        });

        attendanceForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            ui.clearError("attendanceReportError");
            exportAttendanceButton.disabled = true;
            attendanceDetails = null;
            attendanceReportRange = null;
            const values = Object.fromEntries(new FormData(attendanceForm).entries());
            if (Boolean(values.start_date) !== Boolean(values.end_date)) {
                ui.error("attendanceReportError", new Error("Choose both dates, or leave both blank."));
                return;
            }
            try {
                ui.renderLoadingRows(document.getElementById("attendanceReportRows"), 5);
                const result = await PayrollApi.reports.attendance({
                    startDate: values.start_date,
                    endDate: values.end_date,
                });
                if (!Array.isArray(result.details)) {
                    throw new Error("Detailed attendance records couldn't be loaded.");
                }
                attendanceDetails = result.details;
                attendanceReportRange = {
                    startDate: values.start_date,
                    endDate: values.end_date,
                };
                exportAttendanceButton.disabled = false;
                ui.renderRows(
                    document.getElementById("attendanceReportRows"),
                    (result.summary || []).map((item) => [
                        item.status,
                        item.record_count,
                        ui.number(item.worked_hours),
                        ui.number(item.overtime_hours),
                        item.tardiness_minutes,
                    ]),
                    "No attendance report data is available for this range.",
                    5
                );
            } catch (error) {
                ui.renderRows(
                    document.getElementById("attendanceReportRows"),
                    [],
                    "Attendance report couldn't be loaded.",
                    5
                );
                ui.error("attendanceReportError", error);
            }
        });

        financialForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            ui.clearError("financialReportError");
            const periodId = Number(periodSelect.value);
            resetFinancialReport();
            const submitButton = financialForm.querySelector('button[type="submit"]');
            periodSelect.disabled = true;
            submitButton.disabled = true;
            try {
                ui.renderLoadingRows(document.getElementById("remittanceRows"), 3);
                ui.renderLoadingRows(document.getElementById("departmentCostRows"), 4);
                const [remittance, departmentCost] = await Promise.all([
                    PayrollApi.reports.remittance(periodId),
                    PayrollApi.reports.departmentCost(periodId),
                ]);
                const period = availablePeriods.find((item) => Number(item.id) === periodId);
                if (!period) {
                    throw new Error("The selected payroll period is no longer available.");
                }
                if (!Array.isArray(remittance.remittance) || !Array.isArray(departmentCost.departments)) {
                    throw new Error("Payroll report data couldn't be loaded.");
                }
                financialReportData = {
                    periodDetails: {
                        period_id: period.id,
                        period_name: period.name,
                        period_start_date: period.start_date,
                        period_end_date: period.end_date,
                    },
                    remittance: remittance.remittance,
                    departments: departmentCost.departments,
                };
                exportRemittanceButton.disabled = false;
                exportDepartmentCostButton.disabled = false;
                ui.renderRows(
                    document.getElementById("remittanceRows"),
                    remittance.remittance.map((item) => [
                        item.code,
                        item.name,
                        ui.currency(item.amount_php),
                    ]),
                    "No remittance records are available.",
                    3
                );
                ui.renderRows(
                    document.getElementById("departmentCostRows"),
                    departmentCost.departments.map((item) => [
                        item.department_name || "Unassigned",
                        item.employee_count,
                        ui.currency(item.gross_pay_php),
                        ui.currency(item.net_pay_php),
                    ]),
                    "No department cost data is available.",
                    4
                );
            } catch (error) {
                ui.renderRows(
                    document.getElementById("remittanceRows"),
                    [],
                    "Remittance data couldn't be loaded.",
                    3
                );
                ui.renderRows(
                    document.getElementById("departmentCostRows"),
                    [],
                    "Department cost data couldn't be loaded.",
                    4
                );
                ui.error("financialReportError", error);
            } finally {
                periodSelect.disabled = false;
                submitButton.disabled = false;
            }
        });

        if (!financialRoles.includes(user.role)) return;

        try {
            const result = await PayrollApi.payroll.listPeriods();
            const periods = result.periods || [];
            availablePeriods = periods;
            periodSelect.replaceChildren(ui.option("", "Select a period"));
            periods.forEach((period) => {
                periodSelect.append(ui.option(period.id, `${period.name} - ${period.status}`));
            });
        } catch (error) {
            ui.error("financialReportError", error);
        }

    }

    window.PayrollOperations = window.PayrollOperations || {};
    window.PayrollOperations.initReports = initReports;
})();
