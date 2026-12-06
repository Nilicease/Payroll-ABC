(() => {
    "use strict";

    const app = document.getElementById("deductionsApp");
    const form = document.getElementById("deductionForm");
    const rows = document.getElementById("deductionRows");
    const error = document.getElementById("deductionError");
    const saveButton = document.getElementById("saveDeduction");
    const cancelButton = document.getElementById("cancelDeductionEdit");
    let deductions = [];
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
        document.getElementById("deductionFormTitle").textContent = "Add a deduction";
        saveButton.innerHTML = '<i class="icon" data-lucide="plus"></i>Add schedule';
        cancelButton.hidden = true;
        PayrollIcons.render();
    }

    function editDeduction(deduction) {
        editingId = Number(deduction.id);
        form.elements.name.value = deduction.name;
        form.elements.code.value = deduction.code;
        form.elements.rate_percent.value = (Number(deduction.rate_basis_points) / 100).toFixed(2);
        form.elements.monthly_cap_php.value = deduction.monthly_cap_php === null
            ? ""
            : Number(deduction.monthly_cap_php).toFixed(2);
        form.elements.active.checked = Number(deduction.active) === 1;
        document.getElementById("deductionFormTitle").textContent = `Edit ${deduction.name}`;
        saveButton.innerHTML = '<i class="icon" data-lucide="save"></i>Save changes';
        cancelButton.hidden = false;
        form.elements.name.focus();
        PayrollIcons.render();
    }

    function render() {
        rows.replaceChildren();
        if (deductions.length === 0) {
            const row = document.createElement("tr");
            cell(row, "No deduction schedules have been added.").colSpan = 5;
            row.firstElementChild.className = "empty-state";
            rows.append(row);
            return;
        }

        deductions.forEach((deduction) => {
            const row = document.createElement("tr");
            const nameCell = cell(row, deduction.name);
            const code = document.createElement("small");
            code.className = "deduction-code";
            code.textContent = deduction.code;
            nameCell.append(code);
            cell(row, `${(Number(deduction.rate_basis_points) / 100).toFixed(2)}%`);
            cell(row, deduction.monthly_cap_php === null
                ? "No maximum"
                : new Intl.NumberFormat("en-PH", {
                    style: "currency",
                    currency: "PHP",
                    minimumFractionDigits: 2,
                }).format(Number(deduction.monthly_cap_php)));
            cell(row, Number(deduction.active) === 1 ? "Active" : "Inactive");

            const actions = document.createElement("td");
            const actionGroup = document.createElement("div");
            actionGroup.className = "deduction-actions";
            const edit = document.createElement("button");
            edit.className = "btn-secondary btn-small";
            edit.type = "button";
            edit.textContent = "Edit";
            edit.addEventListener("click", () => editDeduction(deduction));
            const remove = document.createElement("button");
            remove.className = "btn-danger btn-small";
            remove.type = "button";
            remove.textContent = "Remove";
            remove.addEventListener("click", () => removeDeduction(deduction, remove));
            actionGroup.append(edit, remove);
            actions.append(actionGroup);
            row.append(actions);
            rows.append(row);
        });
    }

    async function load() {
        const result = await PayrollApi.payroll.deductions();
        deductions = result.deductions || [];
        render();
    }

    async function removeDeduction(deduction, button) {
        const confirmed = await PayrollSession.confirm(
            `Remove the ${deduction.name} schedule? Previously saved payroll records will remain unchanged.`,
            { title: "Remove deduction schedule", confirmLabel: "Remove", danger: true }
        );
        if (!confirmed) return;
        button.disabled = true;
        try {
            await PayrollApi.payroll.deleteDeduction(Number(deduction.id));
            if (editingId === Number(deduction.id)) resetEditor();
            await load();
            PayrollSession.showNotice("Deduction schedule removed.", "success");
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
        const data = new FormData(form);
        const body = {
            code: String(data.get("code") || "").trim().toUpperCase(),
            name: String(data.get("name") || "").trim(),
            rate_basis_points: Math.round(Number(data.get("rate_percent")) * 100),
            monthly_cap_php: data.get("monthly_cap_php") === ""
                ? null
                : Number(data.get("monthly_cap_php")),
            active: data.has("active"),
        };
        try {
            if (editingId === null) {
                await PayrollApi.payroll.createDeduction(body);
            } else {
                await PayrollApi.payroll.updateDeduction({ ...body, id: editingId });
            }
            resetEditor();
            await load();
            PayrollSession.showNotice("Deduction schedule saved.", "success");
        } catch (exception) {
            showError(exception);
        } finally {
            saveButton.disabled = false;
        }
    });

    cancelButton.addEventListener("click", resetEditor);

    async function initialize() {
        PayrollSession.bindLogout();
        try {
            await PayrollSession.requireUser(["admin", "accountant"]);
            await load();
            app.hidden = false;
            PayrollIcons.render();
        } catch (exception) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(exception));
        }
    }

    initialize();
})();
