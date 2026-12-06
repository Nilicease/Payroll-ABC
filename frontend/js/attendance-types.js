(() => {
    "use strict";

    const app = document.getElementById("attendanceTypesApp");
    const form = document.getElementById("attendanceTypeForm");
    const rows = document.getElementById("attendanceTypeRows");
    const error = document.getElementById("attendanceTypeError");
    const saveButton = document.getElementById("saveAttendanceType");
    const cancelButton = document.getElementById("cancelAttendanceTypeEdit");
    let types = [];
    let editingId = null;

    function showError(exception) {
        error.textContent = PayrollSession.handleAuthError(exception);
        error.hidden = false;
    }

    function clearError() {
        error.textContent = "";
        error.hidden = true;
    }

    function cell(row, value) {
        const element = document.createElement("td");
        element.textContent = value;
        row.append(element);
        return element;
    }

    function resetEditor() {
        editingId = null;
        form.reset();
        form.elements.active.checked = true;
        document.getElementById("attendanceTypeFormTitle").textContent = "Add a work type";
        saveButton.innerHTML = '<i class="icon" data-lucide="plus"></i>Add work type';
        cancelButton.hidden = true;
    }

    function editType(type) {
        editingId = Number(type.id);
        form.elements.name.value = type.name;
        form.elements.pays_when_unworked.checked = Number(type.pays_when_unworked) === 1;
        form.elements.is_rest_day.checked = Number(type.is_rest_day) === 1;
        form.elements.active.checked = Number(type.active) === 1;
        document.getElementById("attendanceTypeFormTitle").textContent = `Edit ${type.name}`;
        saveButton.innerHTML = '<i class="icon" data-lucide="save"></i>Save changes';
        cancelButton.hidden = false;
        form.elements.name.focus();
        PayrollIcons.render();
    }

    function render() {
        rows.replaceChildren();
        if (types.length === 0) {
            const row = document.createElement("tr");
            cell(row, "No attendance types are available.").colSpan = 5;
            row.firstElementChild.className = "empty-state";
            rows.append(row);
            return;
        }
        types.forEach((type) => {
            const row = document.createElement("tr");
            cell(row, type.name);
            cell(row, Number(type.pays_when_unworked) === 1 ? "Yes" : "No");
            cell(row, Number(type.is_rest_day) === 1 ? "Yes" : "No");
            cell(row, Number(type.active) === 1 ? "Active" : "Inactive");
            const actions = document.createElement("td");
            const group = document.createElement("div");
            group.className = "attendance-type-actions";
            const edit = document.createElement("button");
            edit.className = "btn-secondary btn-small";
            edit.type = "button";
            edit.textContent = "Edit";
            edit.addEventListener("click", () => editType(type));
            group.append(edit);
            if (Number(type.active) === 1) {
                const remove = document.createElement("button");
                remove.className = "btn-danger btn-small";
                remove.type = "button";
                remove.textContent = "Remove";
                remove.addEventListener("click", () => deactivateType(type, remove));
                group.append(remove);
            }
            actions.append(group);
            row.append(actions);
            rows.append(row);
        });
    }

    function renderLoadError() {
        rows.replaceChildren();
        const row = document.createElement("tr");
        const tableCell = document.createElement("td");
        tableCell.colSpan = 5;
        tableCell.className = "empty-state";
        const message = document.createElement("p");
        message.textContent = "Work type options couldn't be loaded.";
        const retry = document.createElement("button");
        retry.className = "btn-secondary btn-small";
        retry.type = "button";
        retry.textContent = "Try again";
        retry.addEventListener("click", async () => {
            clearError();
            try {
                await load();
            } catch (exception) {
                showError(exception);
            }
        });
        tableCell.append(message, retry);
        row.append(tableCell);
        rows.append(row);
    }

    function renderLoading() {
        rows.replaceChildren();
        for (let rowIndex = 0; rowIndex < 4; rowIndex += 1) {
            const row = document.createElement("tr");
            for (let columnIndex = 0; columnIndex < 5; columnIndex += 1) {
                const tableCell = document.createElement("td");
                const skeleton = document.createElement("span");
                skeleton.className = "skeleton skeleton-cell";
                skeleton.setAttribute("aria-hidden", "true");
                skeleton.style.setProperty(
                    "--skeleton-width",
                    `${[68, 82, 56, 73][(rowIndex + columnIndex) % 4]}%`
                );
                tableCell.append(skeleton);
                row.append(tableCell);
            }
            rows.append(row);
        }
    }

    async function load() {
        renderLoading();
        try {
            const result = await PayrollApi.attendance.manageTypes();
            if (!Array.isArray(result?.attendance_types)) {
                throw new Error("Work type options couldn't be loaded.");
            }
            types = result.attendance_types;
            render();
        } catch (exception) {
            renderLoadError();
            throw exception;
        }
    }

    async function deactivateType(type, button) {
        const confirmed = await PayrollSession.confirm(
            `Remove ${type.name} from new attendance selections? Existing attendance records will keep this work type.`,
            { title: "Remove work type", confirmLabel: "Remove", danger: true }
        );
        if (!confirmed) return;
        button.disabled = true;
        try {
            await PayrollApi.attendance.deleteType(Number(type.id));
            if (editingId === Number(type.id)) resetEditor();
            await load();
            PayrollIcons.render();
            PayrollSession.showNotice("Work type removed from the selection list.", "success");
        } catch (exception) {
            showError(exception);
        } finally {
            button.disabled = false;
        }
    }

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        clearError();
        saveButton.disabled = true;
        const body = {
            name: form.elements.name.value.trim(),
            pays_when_unworked: form.elements.pays_when_unworked.checked,
            is_rest_day: form.elements.is_rest_day.checked,
            active: form.elements.active.checked,
        };
        try {
            if (editingId === null) {
                await PayrollApi.attendance.createType(body);
            } else {
                await PayrollApi.attendance.updateType({ ...body, id: editingId });
            }
            resetEditor();
            await load();
            PayrollIcons.render();
            PayrollSession.showNotice("Attendance work type saved.", "success");
        } catch (exception) {
            showError(exception);
        } finally {
            saveButton.disabled = false;
        }
    });

    cancelButton.addEventListener("click", () => {
        resetEditor();
        PayrollIcons.render();
    });

    async function initialize() {
        PayrollSession.bindLogout();
        try {
            await PayrollSession.requireUser(["admin", "hr"]);
        } catch (exception) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(exception));
            return;
        }

        app.hidden = false;
        try {
            await load();
        } catch (exception) {
            showError(exception);
        }
        PayrollIcons.render();
    }

    initialize();
})();
