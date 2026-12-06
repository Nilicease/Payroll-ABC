(() => {
    "use strict";

    const ui = window.PayrollOperationsUI;

    async function initAttendance() {
        const employeeSelect = document.getElementById("attendanceEmployee");
        const typeSelect = document.getElementById("attendanceType");
        const typeRetry = document.getElementById("attendanceTypeRetry");
        const retryTypesButton = document.getElementById("retryAttendanceTypes");
        const typeLoadError = document.getElementById("attendanceTypeLoadError");
        const form = document.getElementById("attendanceForm");
        const rows = document.getElementById("attendanceRows");
        form.elements.attendance_date.value = PayrollInputs.today();
        employeeSelect.replaceChildren(ui.option("", "Loading employees…"));
        employeeSelect.disabled = true;
        typeSelect.replaceChildren(ui.option("", "Loading work types…"));
        typeSelect.disabled = true;

        async function loadWorkTypes() {
            retryTypesButton.disabled = true;
            typeSelect.disabled = true;
            typeSelect.replaceChildren(ui.option("", "Loading work types…"));
            typeLoadError.hidden = true;
            try {
                const result = await PayrollApi.attendance.types();
                const types = result.attendance_types;
                if (!Array.isArray(types)) {
                    throw new Error("Work type options couldn't be loaded.");
                }
                typeSelect.replaceChildren(ui.option(
                    "",
                    types.length ? "Select a work type" : "No work types available"
                ));
                types.forEach((type) => typeSelect.append(ui.option(type.id, type.name)));
                typeSelect.disabled = types.length === 0;
                typeRetry.hidden = true;
                if (types.length === 0) {
                    typeLoadError.textContent = "No active work types are configured. Add one using Manage work types.";
                    typeLoadError.hidden = false;
                }
                return true;
            } catch (error) {
                typeSelect.replaceChildren(ui.option("", "Work types couldn't be loaded"));
                typeRetry.hidden = false;
                typeLoadError.textContent = PayrollSession.handleAuthError(error);
                typeLoadError.hidden = false;
                return false;
            } finally {
                retryTypesButton.disabled = false;
            }
        }

        retryTypesButton.addEventListener("click", () => {
            void loadWorkTypes();
        });

        async function refreshAttendance() {
            ui.renderLoadingRows(rows, 6);
            let result;
            try {
                result = await PayrollApi.attendance.list();
            } catch (error) {
                ui.renderRows(rows, [], "Attendance records couldn't be loaded.", 6);
                throw error;
            }
            const records = result.attendance || [];
            ui.renderRows(
                rows,
                records.map((record) => [
                    record.attendance_date,
                    `${record.employee_number} - ${ui.employeeName(record)}`,
                    record.attendance_type_name || "—",
                    record.status,
                    ui.number(record.worked_hours),
                    ui.number(record.overtime_hours),
                ]),
                "No attendance records have been recorded.",
                6
            );
        }

        if (form) {
            form.addEventListener("submit", async (event) => {
                event.preventDefault();
                ui.clearError("attendanceError");
                const submit = form.querySelector('button[type="submit"]');
                submit.disabled = true;
                const values = Object.fromEntries(new FormData(form).entries());
                try {
                    if (employeeSelect.disabled || typeSelect.disabled) {
                        throw new Error("Employee and work type options must finish loading before attendance can be saved.");
                    }
                    await PayrollApi.attendance.record(values);
                    PayrollSession.showNotice("Attendance saved.", "success");
                    form.reset();
                    form.elements.attendance_date.value = PayrollInputs.today();
                    form.elements.unpaid_break_minutes.value = "60";
                    form.elements.scheduled_start.value = "08:00";
                    await refreshAttendance();
                } catch (error) {
                    ui.error("attendanceError", error);
                } finally {
                    submit.disabled = false;
                }
            });
        }

        if (employeeSelect && typeSelect) {
            const [employeeResult] = await Promise.allSettled([
                PayrollApi.employees.list(),
                loadWorkTypes(),
            ]);
            const loadErrors = [];
            if (employeeResult.status === "fulfilled") {
                const employees = employeeResult.value.employees || [];
                employeeSelect.replaceChildren(ui.option(
                    "",
                    employees.length ? "Select an employee" : "No employees available"
                ));
                employees.forEach((employee) => {
                    employeeSelect.append(ui.option(
                        employee.id,
                        `${employee.employee_number} - ${ui.employeeName(employee)}`
                    ));
                });
                employeeSelect.disabled = employees.length === 0;
            } else {
                employeeSelect.replaceChildren(ui.option("", "Employees couldn't be loaded"));
                loadErrors.push(PayrollSession.handleAuthError(employeeResult.reason));
            }

            if (loadErrors.length > 0) {
                const error = document.getElementById("attendanceError");
                error.textContent = [...new Set(loadErrors)].join(" ");
                error.hidden = false;
            }
        }

        try {
            await refreshAttendance();
        } catch (error) {
            ui.error("attendanceError", error);
        }
    }

    window.PayrollOperations = window.PayrollOperations || {};
    window.PayrollOperations.initAttendance = initAttendance;
})();
