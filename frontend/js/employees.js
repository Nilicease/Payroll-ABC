(() => {
    "use strict";

    const viewRoles = ["admin", "hr", "manager", "accountant"];
    const manageRoles = PayrollSession.employeeManagementRoles;
    const app = document.getElementById("employeeApp");
    const tableBody = document.getElementById("employeeTableBody");
    const searchBox = document.getElementById("searchBox");
    const departmentFilter = document.getElementById("departmentFilter");
    const addButton = document.getElementById("addBtn");
    const createDialog = document.getElementById("employeeDialog");
    const createForm = document.getElementById("employeeForm");
    const employeeDepartmentSelect = document.getElementById("employeeDepartmentSelect");
    const employeePositionSelect = document.getElementById("employeePositionSelect");
    const createError = document.getElementById("employeeFormError");
    const createButton = document.getElementById("saveEmployeeBtn");
    const employeeStatusField = document.getElementById("employeeStatusField");
    const payDialog = document.getElementById("payDialog");
    const payForm = document.getElementById("payForm");
    const payEmployeeName = document.getElementById("payEmployeeName");
    const payError = document.getElementById("payFormError");
    const payButton = document.getElementById("savePayBtn");
    const statusDialog = document.getElementById("statusDialog");
    const statusForm = document.getElementById("statusForm");
    const statusError = document.getElementById("statusFormError");
    const statusEmployeeName = document.getElementById("statusEmployeeName");
    const statusButton = document.getElementById("saveStatusBtn");
    const deleteDialog = document.getElementById("deleteDialog");
    const deleteMessage = document.getElementById("deleteMessage");
    const deleteError = document.getElementById("deleteError");
    const deleteButton = document.getElementById("confirmDeleteBtn");

    let employees = [];
    let departments = [];
    let positions = [];
    let canManage = false;
    let currentRole = "";
    let editingDetailsEmployeeId = null;
    let editingEmployeeId = null;
    let editingPayEmployeeId = null;
    let terminatingEmployeeId = null;

    function fullName(employee) {
        return [
            employee.first_name,
            employee.middle_name,
            employee.last_name,
        ].filter(Boolean).join(" ");
    }

    function departmentName(id, employee) {
        return departments.find((department) => String(department.id) === String(id))?.department_name
            || employee?.department_name
            || (id ? `Department ${id}` : "Unassigned");
    }

    function positionName(id, employee) {
        return positions.find((position) => String(position.id) === String(id))?.position_name
            || employee?.position_name
            || (id ? `Position ${id}` : "Unassigned");
    }

    function setError(element, error) {
        element.textContent = PayrollSession.handleAuthError(error);
        element.hidden = false;
    }

    function makeCell(value) {
        const cell = document.createElement("td");
        cell.textContent = value;
        return cell;
    }

    function makeAction(label, icon, className, handler) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = className;
        button.innerHTML = `<i class="icon" data-lucide="${icon}" aria-hidden="true"></i><span>${label}</span>`;
        button.addEventListener("click", handler);
        return button;
    }

    function renderEmployees() {
        const query = searchBox.value.trim().toLowerCase();
        const departmentId = departmentFilter.value;
        const visibleEmployees = employees.filter((employee) => {
            const matchesSearch = [
                employee.employee_number,
                employee.first_name,
                employee.middle_name,
                employee.last_name,
            ].some((value) => String(value || "").toLowerCase().includes(query));
            const matchesDepartment = !departmentId
                || String(employee.department_id || "") === departmentId;
            return matchesSearch && matchesDepartment;
        });

        tableBody.replaceChildren();
        if (visibleEmployees.length === 0) {
            const row = document.createElement("tr");
            const cell = makeCell(query || departmentId
                ? "No employees match these filters."
                : "No employee records yet. Add the first employee to get started.");
            cell.colSpan = canManage ? 6 : 5;
            cell.className = "empty-state";
            row.appendChild(cell);
            tableBody.appendChild(row);
            return;
        }

        visibleEmployees.forEach((employee, index) => {
            const row = document.createElement("tr");
            row.style.setProperty("--row-delay", `${Math.min(index, 8) * 25}ms`);
            const nameCell = document.createElement("td");
            const name = document.createElement("strong");
            const email = document.createElement("small");
            name.className = "employee-name";
            name.textContent = fullName(employee) || "Unnamed employee";
            email.className = "employee-email";
            email.textContent = employee.email || "No email provided";
            nameCell.append(name, email);

            const status = String(employee.employment_status || "active");
            const statusCell = document.createElement("td");
            const badge = document.createElement("span");
            badge.className = `badge ${status === "active" ? "badge-success" : status === "terminated" ? "badge-danger" : "badge-warning"}`;
            badge.textContent = status;
            statusCell.appendChild(badge);

            row.append(
                makeCell(employee.employee_number),
                nameCell,
                makeCell(departmentName(employee.department_id, employee)),
                makeCell(positionName(employee.position_id, employee)),
                statusCell,
            );

            if (canManage) {
                const actionsCell = document.createElement("td");
                const actions = document.createElement("div");
                actions.className = "table-actions";
                actions.appendChild(makeAction(
                    "Edit details",
                    "pencil-line",
                    "btn-secondary btn-small",
                    () => openDetailsDialog(employee),
                ));
                actions.appendChild(makeAction(
                    "Edit pay",
                    "banknote",
                    "btn-secondary btn-small",
                    () => openPayDialog(employee),
                ));
                actions.appendChild(makeAction(
                    "Edit status",
                    "pencil",
                    "btn-secondary btn-small",
                    () => openStatusDialog(employee),
                ));
                if (status !== "terminated") {
                    actions.appendChild(makeAction(
                        "Terminate",
                        "user-x",
                        "btn-danger btn-small",
                        () => openDeleteDialog(employee),
                    ));
                }
                actionsCell.appendChild(actions);
                row.appendChild(actionsCell);
            }

            tableBody.appendChild(row);
        });
        PayrollIcons.render(tableBody);
    }

    function updateDepartmentFilter() {
        const selected = departmentFilter.value;
        departmentFilter.replaceChildren(new Option("All departments", ""));
        const filterDepartments = departments.length > 0
            ? departments
            : [...new Map(employees
                .filter((employee) => employee.department_id !== null)
                .map((employee) => [
                    String(employee.department_id),
                    { id: employee.department_id, department_name: employee.department_name },
                ])).values()];
        filterDepartments.forEach((department) => {
            departmentFilter.add(new Option(
                department.department_name || `Department ${department.id}`,
                String(department.id)
            ));
        });
        departmentFilter.value = filterDepartments.some((department) => String(department.id) === selected)
            ? selected
            : "";
    }

    function updateAssignmentOptions(select, records, nameField, placeholder) {
        const selected = select.value;
        select.replaceChildren(new Option(placeholder, ""));
        records.forEach((record) => {
            select.add(new Option(record[nameField], String(record.id)));
        });
        select.value = records.some((record) => String(record.id) === selected) ? selected : "";
    }

    function updatePositionOptions() {
        const departmentId = employeeDepartmentSelect.value;
        const available = departmentId
            ? positions.filter((position) =>
                position.department_id === null || String(position.department_id) === departmentId
            )
            : positions.filter((position) => !position.department_id);
        updateAssignmentOptions(employeePositionSelect, available, "position_name", "Unassigned");
    }

    function updateStats() {
        document.getElementById("statTotal").textContent = String(employees.length);
        document.getElementById("statActive").textContent = String(
            employees.filter((employee) => employee.employment_status === "active").length,
        );
        document.getElementById("statInactive").textContent = String(
            employees.filter((employee) => employee.employment_status === "inactive").length,
        );
        document.getElementById("statTerminated").textContent = String(
            employees.filter((employee) => employee.employment_status === "terminated").length,
        );
    }

    function renderLoadingRows() {
        tableBody.replaceChildren();
        const columnCount = canManage ? 6 : 5;
        for (let rowIndex = 0; rowIndex < 4; rowIndex += 1) {
            const row = document.createElement("tr");
            for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
                const cell = document.createElement("td");
                const skeleton = document.createElement("span");
                skeleton.className = "skeleton skeleton-cell";
                skeleton.setAttribute("aria-hidden", "true");
                skeleton.style.setProperty(
                    "--skeleton-width",
                    `${[68, 82, 56, 73][(rowIndex + columnIndex) % 4]}%`
                );
                cell.append(skeleton);
                row.append(cell);
            }
            tableBody.append(row);
        }
    }

    async function loadEmployees() {
        renderLoadingRows();

        try {
            const employeeResult = await PayrollApi.employees.list();
            employees = employeeResult.employees || [];
            if (currentRole === "accountant") {
                departments = [];
                positions = [];
            } else {
                const [departmentResult, positionResult] = await Promise.all([
                    PayrollApi.organization.departments(),
                    PayrollApi.organization.positions(),
                ]);
                departments = departmentResult.departments || [];
                positions = positionResult.positions || [];
            }
            updateDepartmentFilter();
            updateAssignmentOptions(employeeDepartmentSelect, departments, "department_name", "Unassigned");
            updatePositionOptions();
            updateStats();
            renderEmployees();
        } catch (error) {
            setError(document.querySelector("[data-app-notice]"), error);
            tableBody.replaceChildren();
        }
    }

    function resetCreateForm() {
        editingDetailsEmployeeId = null;
        createForm.reset();
        createForm.elements.email.readOnly = false;
        createForm.elements.email.title = "";
        document.getElementById("employeeDialogEyebrow").textContent = "NEW EMPLOYEE";
        document.getElementById("employeeDialogTitle").textContent = "Add employee";
        createButton.innerHTML = '<i class="icon" data-lucide="user-plus"></i>Create employee';
        employeeStatusField.hidden = true;
        createForm.elements.hire_date.value = PayrollInputs.today();
        updatePositionOptions();
        createError.textContent = "";
        createError.hidden = true;
        PayrollIcons.render();
    }

    function openDetailsDialog(employee) {
        editingDetailsEmployeeId = Number(employee.id);
        createForm.elements.employee_number.value = employee.employee_number || "";
        createForm.elements.first_name.value = employee.first_name || "";
        createForm.elements.middle_name.value = employee.middle_name || "";
        createForm.elements.last_name.value = employee.last_name || "";
        createForm.elements.email.value = employee.email || "";
        createForm.elements.email.readOnly = currentRole === "hr";
        createForm.elements.email.title = currentRole === "hr"
            ? "Only administrators can change an employee email address."
            : "";
        createForm.elements.phone.value = employee.phone || "";
        createForm.elements.sex.value = employee.sex || "unspecified";
        createForm.elements.birthday.value = employee.birthday || "";
        createForm.elements.civil_status.value = employee.civil_status || "single";
        createForm.elements.hire_date.value = employee.hire_date || "";
        createForm.elements.department_id.value = employee.department_id || "";
        updatePositionOptions();
        createForm.elements.position_id.value = employee.position_id || "";
        createForm.elements.pay_type.value = employee.pay_type || "monthly";
        createForm.elements.base_rate.value = Number(employee.base_rate_php || 0).toFixed(2);
        createForm.elements.allowance.value = Number(employee.allowance_php || 0).toFixed(2);
        createForm.elements.employment_status.value = employee.employment_status || "active";
        employeeStatusField.hidden = false;
        document.getElementById("employeeDialogEyebrow").textContent = "EMPLOYEE DETAILS";
        document.getElementById("employeeDialogTitle").textContent = "Edit employee";
        createButton.innerHTML = '<i class="icon" data-lucide="save"></i>Save changes';
        createError.textContent = "";
        createError.hidden = true;
        window.PayrollSelects.refresh(createForm);
        createDialog.showModal();
        PayrollIcons.render();
    }

    function openPayDialog(employee) {
        editingPayEmployeeId = Number(employee.id);
        payEmployeeName.textContent = `${fullName(employee)} - ${employee.employee_number}`;
        payForm.elements.pay_type.value = employee.pay_type || "monthly";
        payForm.elements.base_rate.value = Number(employee.base_rate_php || 0).toFixed(2);
        payForm.elements.allowance.value = Number(employee.allowance_php || 0).toFixed(2);
        payError.textContent = "";
        payError.hidden = true;
        window.PayrollSelects.refresh(payForm);
        payDialog.showModal();
    }

    function openStatusDialog(employee) {
        editingEmployeeId = Number(employee.id);
        statusEmployeeName.textContent = `${fullName(employee)} · ${employee.employee_number}`;
        statusForm.elements.employment_status.value = employee.employment_status;
        statusError.textContent = "";
        statusError.hidden = true;
        window.PayrollSelects.refresh(statusForm);
        statusDialog.showModal();
    }

    function openDeleteDialog(employee) {
        terminatingEmployeeId = Number(employee.id);
        deleteMessage.textContent = `Mark ${fullName(employee)} (${employee.employee_number}) as terminated?`;
        deleteError.textContent = "";
        deleteError.hidden = true;
        deleteDialog.showModal();
    }

    function closeOnBackdrop(dialog, event) {
        if (event.target === dialog) dialog.close();
    }

    async function initialize() {
        try {
            const user = await PayrollSession.requireUser(viewRoles);
            currentRole = user.role;
            canManage = manageRoles.includes(user.role);
            document.querySelectorAll("[data-manage-only]").forEach((element) => {
                element.hidden = !canManage;
            });
            PayrollSession.bindLogout();
            app.hidden = false;
            await loadEmployees();
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    addButton.addEventListener("click", () => {
        resetCreateForm();
        createDialog.showModal();
    });
    document.querySelectorAll("[data-close-employee]").forEach((button) => {
        button.addEventListener("click", () => createDialog.close());
    });
    document.querySelectorAll("[data-close-status]").forEach((button) => {
        button.addEventListener("click", () => statusDialog.close());
    });
    document.querySelectorAll("[data-close-pay]").forEach((button) => {
        button.addEventListener("click", () => payDialog.close());
    });
    document.querySelectorAll("[data-close-delete]").forEach((button) => {
        button.addEventListener("click", () => deleteDialog.close());
    });
    [createDialog, payDialog, statusDialog, deleteDialog].forEach((dialog) => {
        dialog.addEventListener("click", (event) => closeOnBackdrop(dialog, event));
    });
    createDialog.addEventListener("close", resetCreateForm);
    statusDialog.addEventListener("close", () => {
        editingEmployeeId = null;
        statusForm.reset();
    });
    payDialog.addEventListener("close", () => {
        editingPayEmployeeId = null;
        payForm.reset();
    });
    deleteDialog.addEventListener("close", () => {
        terminatingEmployeeId = null;
    });
    searchBox.addEventListener("input", renderEmployees);
    departmentFilter.addEventListener("change", renderEmployees);
    employeeDepartmentSelect.addEventListener("change", updatePositionOptions);

    createForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        createButton.disabled = true;
        createError.hidden = true;
        const isEditing = editingDetailsEmployeeId !== null;
        const formData = new FormData(createForm);
        const body = Object.fromEntries(formData.entries());
        for (const key of ["department_id", "position_id"]) {
            body[key] = body[key] ? Number(body[key]) : null;
        }
        body.base_rate = Number(body.base_rate);
        body.allowance = Number(body.allowance);

        try {
            if (!isEditing) {
                delete body.employment_status;
                await PayrollApi.employees.create(body);
            } else {
                body.employee_id = editingDetailsEmployeeId;
                await PayrollApi.employees.update(body);
            }
            createDialog.close();
            await loadEmployees();
            PayrollSession.showNotice(
                isEditing ? "Employee details updated." : "Employee created.",
                "success"
            );
        } catch (error) {
            setError(createError, error);
        } finally {
            createButton.disabled = false;
        }
    });

    statusForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        statusButton.disabled = true;
        statusError.hidden = true;
        const status = statusForm.elements.employment_status.value;
        const employee = employees.find((item) => Number(item.id) === editingEmployeeId);
        if (!employee) {
            setError(statusError, new Error("The employee record is no longer available."));
            statusButton.disabled = false;
            return;
        }
        if (employee.employment_status === status) {
            statusDialog.close();
            return;
        }

        try {
            await PayrollApi.employees.setStatus({
                employee_id: editingEmployeeId,
                employment_status: status,
            });
            statusDialog.close();
            await loadEmployees();
            PayrollSession.showNotice("Employment status updated.", "success");
        } catch (error) {
            setError(statusError, error);
        } finally {
            statusButton.disabled = false;
        }
    });

    payForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        payButton.disabled = true;
        payError.hidden = true;
        try {
            const values = Object.fromEntries(new FormData(payForm).entries());
            await PayrollApi.employees.updateCompensation({
                employee_id: editingPayEmployeeId,
                pay_type: values.pay_type,
                base_rate: Number(values.base_rate),
                allowance: Number(values.allowance),
            });
            payDialog.close();
            await loadEmployees();
            PayrollSession.showNotice("Employee pay details updated.", "success");
        } catch (error) {
            setError(payError, error);
        } finally {
            payButton.disabled = false;
        }
    });

    document.getElementById("confirmDeleteBtn").addEventListener("click", async () => {
        if (terminatingEmployeeId === null) return;
        deleteButton.disabled = true;
        deleteError.hidden = true;
        try {
            await PayrollApi.employees.setStatus({
                employee_id: terminatingEmployeeId,
                employment_status: "terminated",
            });
            deleteDialog.close();
            await loadEmployees();
            PayrollSession.showNotice("Employee marked as terminated.", "success");
        } catch (error) {
            setError(deleteError, error);
        } finally {
            deleteButton.disabled = false;
        }
    });

    initialize();
})();
