(() => {
    "use strict";

    const app = document.getElementById("organizationApp");
    const departmentForm = document.getElementById("departmentForm");
    const positionForm = document.getElementById("positionForm");
    const departmentRows = document.getElementById("departmentRows");
    const positionRows = document.getElementById("positionRows");
    const departmentSelect = document.getElementById("positionDepartment");
    const editDialog = document.getElementById("organizationEditDialog");
    const editForm = document.getElementById("organizationEditForm");
    const editDepartmentSelect = document.getElementById("editPositionDepartment");
    let departments = [];
    let positions = [];
    let editingKind = null;
    let editingId = null;

    function renderRows(body, rows, emptyMessage) {
        body.replaceChildren();
        if (rows.length === 0) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");
            cell.colSpan = 3;
            cell.className = "empty-state";
            cell.textContent = emptyMessage;
            row.append(cell);
            body.append(row);
            return;
        }

        rows.forEach((values) => {
            const row = document.createElement("tr");
            values.forEach((value) => {
                const cell = document.createElement("td");
                if (value instanceof Node) {
                    cell.append(value);
                } else {
                    cell.textContent = value || "—";
                }
                row.append(cell);
            });
            body.append(row);
        });
    }

    function showError(id, error) {
        const element = document.getElementById(id);
        element.textContent = PayrollSession.handleAuthError(error);
        element.hidden = false;
    }

    function clearError(id) {
        const element = document.getElementById(id);
        element.textContent = "";
        element.hidden = true;
    }

    function editButton(label, handler) {
        const button = document.createElement("button");
        button.className = "btn-secondary btn-small";
        button.type = "button";
        button.textContent = "Edit";
        button.setAttribute("aria-label", `Edit ${label}`);
        button.addEventListener("click", handler);
        return button;
    }

    function openDepartmentEditor(department) {
        editingKind = "department";
        editingId = Number(department.id);
        document.getElementById("organizationEditEyebrow").textContent = "DEPARTMENT";
        document.getElementById("organizationEditTitle").textContent = "Edit department";
        document.getElementById("editDepartmentNameField").hidden = false;
        document.getElementById("editDepartmentDescriptionField").hidden = false;
        document.getElementById("editPositionNameField").hidden = true;
        document.getElementById("editPositionDepartmentField").hidden = true;
        editForm.elements.department_name.disabled = false;
        editForm.elements.descriptions.disabled = false;
        editForm.elements.position_name.disabled = true;
        editForm.elements.department_id.disabled = true;
        editForm.elements.department_name.required = true;
        editForm.elements.department_name.value = department.department_name;
        editForm.elements.descriptions.value = department.descriptions || "";
        editDialog.showModal();
    }

    function openPositionEditor(position) {
        editingKind = "position";
        editingId = Number(position.id);
        document.getElementById("organizationEditEyebrow").textContent = "POSITION";
        document.getElementById("organizationEditTitle").textContent = "Edit position";
        document.getElementById("editDepartmentNameField").hidden = true;
        document.getElementById("editDepartmentDescriptionField").hidden = true;
        document.getElementById("editPositionNameField").hidden = false;
        document.getElementById("editPositionDepartmentField").hidden = false;
        editForm.elements.department_name.disabled = true;
        editForm.elements.descriptions.disabled = true;
        editForm.elements.position_name.disabled = false;
        editForm.elements.department_id.disabled = false;
        editForm.elements.department_name.required = false;
        editForm.elements.position_name.required = true;
        editForm.elements.position_name.value = position.position_name;
        editDepartmentSelect.replaceChildren(new Option("No department", ""));
        departments.forEach((department) => {
            editDepartmentSelect.add(new Option(department.department_name, String(department.id)));
        });
        editDepartmentSelect.value = position.department_id || "";
        window.PayrollSelects.refresh(editForm);
        editDialog.showModal();
    }

    async function loadDepartments() {
        const result = await PayrollApi.organization.departments();
        departments = result.departments || [];
        renderRows(departmentRows, departments.map((department) => [
            department.department_name,
            department.descriptions,
            editButton(department.department_name, () => openDepartmentEditor(department)),
        ]), "No departments yet. Add one above.");

        const selected = departmentSelect.value;
        departmentSelect.replaceChildren(new Option("No department", ""));
        departments.forEach((department) => {
            departmentSelect.add(new Option(department.department_name, department.id));
        });
        if (departments.some((department) => String(department.id) === selected)) {
            departmentSelect.value = selected;
        }
    }

    async function loadPositions() {
        const result = await PayrollApi.organization.positions();
        positions = result.positions || [];
        renderRows(positionRows, positions.map((position) => [
            position.position_name,
            position.department_name,
            editButton(position.position_name, () => openPositionEditor(position)),
        ]), "No positions yet. Add one above.");
    }

    departmentForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        clearError("departmentError");
        const submit = departmentForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await PayrollApi.organization.createDepartment(
                Object.fromEntries(new FormData(departmentForm).entries())
            );
            departmentForm.reset();
            await loadDepartments();
            PayrollSession.showNotice("Department added.", "success");
        } catch (error) {
            showError("departmentError", error);
        } finally {
            submit.disabled = false;
        }
    });

    positionForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        clearError("positionError");
        const submit = positionForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await PayrollApi.organization.createPosition(
                Object.fromEntries(new FormData(positionForm).entries())
            );
            positionForm.reset();
            await loadPositions();
            PayrollSession.showNotice("Position added.", "success");
        } catch (error) {
            showError("positionError", error);
        } finally {
            submit.disabled = false;
        }
    });

    editForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        clearError("organizationEditError");
        const submit = editForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        const values = Object.fromEntries(new FormData(editForm).entries());
        values.id = editingId;
        try {
            if (editingKind === "department") {
                await PayrollApi.organization.updateDepartment(values);
                await Promise.all([loadDepartments(), loadPositions()]);
                PayrollSession.showNotice("Department updated.", "success");
            } else {
                values.department_id = values.department_id ? Number(values.department_id) : null;
                await PayrollApi.organization.updatePosition(values);
                await loadPositions();
                PayrollSession.showNotice("Position updated.", "success");
            }
            editDialog.close();
        } catch (error) {
            showError("organizationEditError", error);
        } finally {
            submit.disabled = false;
        }
    });

    document.querySelectorAll("[data-close-organization-edit]").forEach((button) => {
        button.addEventListener("click", () => editDialog.close());
    });

    editDialog.addEventListener("close", () => {
        editingKind = null;
        editingId = null;
        editForm.reset();
        clearError("organizationEditError");
    });

    async function initialize() {
        PayrollSession.bindLogout();
        try {
            await PayrollSession.requireUser(["admin", "hr"]);
            app.hidden = false;
            await Promise.all([loadDepartments(), loadPositions()]);
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    initialize();
})();
