(() => {
    "use strict";

    const ui = window.PayrollOperationsUI;

    async function initAdministration(user) {
        if (user.role === "admin") {
            initUsers(user.id);
        }
        if (["admin", "hr", "accountant"].includes(user.role)) {
            initHolidays(user);
        }
    }

    async function initUsers(currentUserId) {
        const form = document.getElementById("userForm");
        const rows = document.getElementById("userRows");
        const roleSelect = document.getElementById("userRole");
        const emailField = document.getElementById("userEmailField");
        const employeeField = document.getElementById("userEmployeeField");
        const employeeSelect = document.getElementById("userEmployee");
        const linkForm = document.getElementById("linkEmployeeForm");
        const linkUserSelect = document.getElementById("linkEmployeeAccount");
        const linkEmployeeSelect = document.getElementById("linkEmployeeNumber");
        const linkSubmit = linkForm.querySelector('button[type="submit"]');

        async function loadAvailableEmployees() {
            const result = await PayrollApi.users.availableEmployees();
            employeeSelect.replaceChildren(ui.option("", "Select an EMP number"));
            (result.employees || []).forEach((employee) => {
                employeeSelect.append(ui.option(
                    employee.employee_number,
                    `${employee.employee_number} · ${ui.employeeName(employee)} · ${employee.email}`
                ));
            });
        }

        async function loadLinkableEmployees() {
            const result = await PayrollApi.users.unlinkedEmployees();
            const employees = result.employees || [];
            linkEmployeeSelect.replaceChildren(ui.option(
                "",
                employees.length > 0 ? "Select an EMP number" : "No unlinked employee records"
            ));
            employees.forEach((employee) => {
                linkEmployeeSelect.append(ui.option(
                    employee.employee_number,
                    `${employee.employee_number} · ${ui.employeeName(employee)}`
                ));
            });
            linkEmployeeSelect.disabled = employees.length === 0;
            updateLinkSubmit();
        }

        function updateLinkSubmit() {
            linkSubmit.disabled = !linkUserSelect.value || !linkEmployeeSelect.value;
        }

        function updateAccountFields() {
            const employeeRole = roleSelect.value === "employee";
            emailField.hidden = employeeRole;
            emailField.querySelector("input").required = !employeeRole;
            employeeField.hidden = !employeeRole;
            employeeSelect.required = employeeRole;
        }

        async function loadUsers() {
            ui.renderLoadingRows(rows, 6);
            try {
                const result = await PayrollApi.users.list();
                const accounts = result.users || [];
                const unlinkedAccounts = accounts.filter(
                    (account) => account.role === "employee" && account.employee_id === null
                );
                linkUserSelect.replaceChildren(ui.option(
                    "",
                    unlinkedAccounts.length > 0 ? "Select an employee login" : "No unlinked employee logins"
                ));
                unlinkedAccounts.forEach((account) => {
                    linkUserSelect.append(ui.option(account.id, account.email));
                });
                linkForm.hidden = unlinkedAccounts.length === 0;
                updateLinkSubmit();
                ui.renderRows(rows, accounts.map((account) => {
                    if (Number(account.id) === Number(currentUserId)) {
                        const current = document.createElement("span");
                        current.className = "badge";
                        current.textContent = "Current account";
                        return [
                            account.email,
                            account.role,
                            account.employee_number || (account.role === "employee" ? "Not linked" : "—"),
                            account.status,
                            account.created_at,
                            current,
                        ];
                    }
                    const action = ui.actionButton(
                        account.status === "active" ? "Deactivate" : "Activate",
                        account.status === "active" ? "btn-secondary btn-small" : "btn-primary btn-small",
                        async (button) => {
                            const nextStatus = account.status === "active" ? "inactive" : "active";
                            const confirmed = await PayrollSession.confirm(
                                `${nextStatus === "inactive" ? "Deactivate" : "Activate"} ${account.email}?`,
                                {
                                    title: `${nextStatus === "inactive" ? "Deactivate" : "Activate"} account`,
                                    confirmLabel: nextStatus === "inactive" ? "Deactivate" : "Activate",
                                    danger: nextStatus === "inactive",
                                }
                            );
                            if (!confirmed) return;
                            button.disabled = true;
                            try {
                                await PayrollApi.users.setStatus({ user_id: account.id, status: nextStatus });
                                await loadUsers();
                            } catch (error) {
                                ui.error("userError", error);
                            } finally {
                                button.disabled = false;
                            }
                        }
                    );
                    return [
                        account.email,
                        account.role,
                        account.employee_number || (account.role === "employee" ? "Not linked" : "—"),
                        account.status,
                        account.created_at,
                        action,
                    ];
                }), "No user accounts were found.", 6);
            } catch (error) {
                ui.renderRows(rows, [], "User accounts couldn't be loaded.", 6);
                throw error;
            }
        }

        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            ui.clearError("userError");
            const submit = form.querySelector('button[type="submit"]');
            submit.disabled = true;
            try {
                const values = Object.fromEntries(new FormData(form).entries());
                if (values.role === "employee") {
                    delete values.email;
                } else {
                    delete values.employee_number;
                }
                await PayrollApi.users.create(values);
                PayrollSession.showNotice("User account created.", "success");
                form.reset();
                updateAccountFields();
                await Promise.all([loadUsers(), loadAvailableEmployees(), loadLinkableEmployees()]);
            } catch (error) {
                ui.error("userError", error);
            } finally {
                submit.disabled = false;
            }
        });

        linkForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            ui.clearError("linkEmployeeError");
            linkSubmit.disabled = true;
            try {
                const values = Object.fromEntries(new FormData(linkForm).entries());
                values.user_id = Number(values.user_id);
                await PayrollApi.users.linkEmployee(values);
                linkForm.reset();
                PayrollSession.showNotice("Employee login linked to the selected EMP number.", "success");
                await Promise.all([loadUsers(), loadAvailableEmployees(), loadLinkableEmployees()]);
            } catch (error) {
                ui.error("linkEmployeeError", error);
            } finally {
                updateLinkSubmit();
            }
        });

        try {
            await Promise.all([loadUsers(), loadAvailableEmployees(), loadLinkableEmployees()]);
            updateAccountFields();
        } catch (error) {
            ui.error("userError", error);
        }

        roleSelect.addEventListener("change", updateAccountFields);
        linkUserSelect.addEventListener("change", updateLinkSubmit);
        linkEmployeeSelect.addEventListener("change", updateLinkSubmit);
    }

    async function initHolidays(user) {
        const form = document.getElementById("holidayForm");
        const rows = document.getElementById("holidayRows");
        const editDialog = document.getElementById("holidayEditDialog");
        const editForm = document.getElementById("holidayEditForm");
        const canCreate = ["admin", "accountant"].includes(user.role);
        const canManage = ["admin", "hr", "accountant"].includes(user.role);
        let editingId = null;

        async function loadHolidays() {
            const columnCount = canManage ? 6 : 5;
            ui.renderLoadingRows(rows, columnCount);
            try {
                const result = await PayrollApi.holidays.list();
                ui.renderRows(rows, (result.holidays || []).map((holiday) => {
                    const values = [
                        holiday.holiday_date,
                        holiday.name,
                        holiday.holiday_type.replaceAll("_", " "),
                        `${ui.number(Number(holiday.multiplier_basis_points) / 10000)}x`,
                        Number(holiday.active) === 1 ? "Active" : "Inactive",
                    ];
                    if (canManage) {
                        const actions = document.createElement("div");
                        actions.className = "table-actions";
                        actions.append(
                            ui.actionButton("Edit", "btn-secondary btn-small", () => {
                                editingId = Number(holiday.id);
                                editForm.elements.name.value = holiday.name;
                                editForm.elements.holiday_date.value = holiday.holiday_date;
                                editForm.elements.holiday_type.value = holiday.holiday_type;
                                editForm.elements.multiplier_percent.value = String(
                                    Number(holiday.multiplier_basis_points) / 100
                                );
                                editForm.elements.active.checked = Number(holiday.active) === 1;
                                ui.clearError("holidayEditError");
                                window.PayrollSelects.refresh(editForm);
                                editDialog.showModal();
                            }),
                            ui.actionButton("Delete", "btn-danger btn-small", (button) => {
                                void deleteHoliday(holiday, button);
                            })
                        );
                        values.push(actions);
                    }
                    return values;
                }), "No holidays are configured.", columnCount);
            } catch (error) {
                ui.renderRows(rows, [], "Holiday data couldn't be loaded.", columnCount);
                throw error;
            }
        }

        async function deleteHoliday(holiday, button) {
            const confirmed = await PayrollSession.confirm(
                `Delete ${holiday.name} from the holiday calendar? This won't change payroll that has already been processed.`,
                { title: "Delete holiday", confirmLabel: "Delete", danger: true }
            );
            if (!confirmed) return;
            button.disabled = true;
            ui.clearError("holidayError");
            try {
                await PayrollApi.holidays.delete(Number(holiday.id));
                await loadHolidays();
                PayrollSession.showNotice("Holiday deleted.", "success");
            } catch (error) {
                ui.error("holidayError", error);
            } finally {
                button.disabled = false;
            }
        }

        if (canCreate && form) {
            form.addEventListener("submit", async (event) => {
                event.preventDefault();
                ui.clearError("holidayError");
                const submit = form.querySelector('button[type="submit"]');
                submit.disabled = true;
                try {
                    await PayrollApi.holidays.create(Object.fromEntries(new FormData(form).entries()));
                    PayrollSession.showNotice("Holiday added to the calendar.", "success");
                    form.reset();
                    await loadHolidays();
                } catch (error) {
                    ui.error("holidayError", error);
                } finally {
                    submit.disabled = false;
                }
            });

        }

        if (canManage) {
            editForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                ui.clearError("holidayEditError");
                const submit = editForm.querySelector('button[type="submit"]');
                submit.disabled = true;
                try {
                    const values = Object.fromEntries(new FormData(editForm).entries());
                    const multiplierPercent = Number(values.multiplier_percent);
                    await PayrollApi.holidays.update({
                        id: editingId,
                        name: values.name.trim(),
                        holiday_date: values.holiday_date,
                        holiday_type: values.holiday_type,
                        multiplier_basis_points: multiplierPercent * 100,
                        active: editForm.elements.active.checked,
                    });
                    editDialog.close();
                    await loadHolidays();
                    PayrollSession.showNotice("Holiday updated.", "success");
                } catch (error) {
                    ui.error("holidayEditError", error);
                } finally {
                    submit.disabled = false;
                }
            });

            document.querySelectorAll("[data-close-holiday]").forEach((button) => {
                button.addEventListener("click", () => editDialog.close());
            });
            editDialog.addEventListener("close", () => {
                editingId = null;
                editForm.reset();
                ui.clearError("holidayEditError");
            });
        }

        try {
            await loadHolidays();
        } catch (error) {
            ui.error("holidayError", error);
        }
    }

    window.PayrollOperations = window.PayrollOperations || {};
    window.PayrollOperations.initAdministration = initAdministration;
})();
