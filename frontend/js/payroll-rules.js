(() => {
    "use strict";

    const app = document.getElementById("payrollRulesApp");
    const form = document.getElementById("payrollRulesForm");
    const formError = document.getElementById("payrollRulesError");
    const saveButton = document.getElementById("savePayrollRules");
    const taxBracketRows = document.getElementById("taxBracketRows");
    const holidayRows = document.getElementById("holidayRuleRows");
    const holidayError = document.getElementById("holidayRulesError");

    function showError(element, error) {
        element.textContent = PayrollSession.handleAuthError(error);
        element.hidden = false;
    }

    function clearError(element) {
        element.textContent = "";
        element.hidden = true;
    }

    function appendTextCell(row, value) {
        const cell = document.createElement("td");
        cell.textContent = value;
        row.append(cell);
        return cell;
    }

    function renderTaxBrackets(brackets) {
        taxBracketRows.replaceChildren();
        brackets.forEach((bracket, index) => {
            const row = document.createElement("tr");
            const limitCell = document.createElement("td");
            const limit = document.createElement("input");
            limit.className = "form-control rules-number";
            limit.type = "number";
            limit.min = "0";
            limit.step = "0.01";
            limit.required = index < brackets.length - 1;
            limit.value = bracket.upper_bound_php === null ? "" : Number(bracket.upper_bound_php);
            limit.placeholder = index === brackets.length - 1 ? "No upper limit" : "Annual limit";
            limit.setAttribute("aria-label", `Annual taxable income limit ${index + 1}`);
            limit.dataset.bracketUpper = "";
            limitCell.append(limit);
            row.append(limitCell);

            const rateCell = document.createElement("td");
            const rate = document.createElement("input");
            rate.className = "form-control rules-number";
            rate.type = "number";
            rate.min = "0";
            rate.max = "100";
            rate.step = "0.01";
            rate.required = true;
            rate.value = (Number(bracket.marginal_rate_basis_points) / 100).toFixed(2);
            rate.setAttribute("aria-label", `Marginal tax rate ${index + 1}`);
            rate.dataset.bracketRate = "";
            rateCell.append(rate);
            row.append(rateCell);
            taxBracketRows.append(row);
        });
    }

    function renderHolidays(holidays) {
        holidayRows.replaceChildren();
        if (holidays.length === 0) {
            const row = document.createElement("tr");
            appendTextCell(row, "No holidays have been added.").colSpan = 5;
            row.firstElementChild.className = "empty-state";
            holidayRows.append(row);
            return;
        }

        holidays.forEach((holiday) => {
            const row = document.createElement("tr");
            appendTextCell(row, holiday.holiday_date);
            appendTextCell(row, holiday.name);
            appendTextCell(row, holiday.holiday_type.replaceAll("_", " "));
            const actionCell = document.createElement("td");
            const updateForm = document.createElement("form");
            updateForm.className = "holiday-multiplier-form";
            const input = document.createElement("input");
            input.className = "form-control";
            input.type = "number";
            input.min = "0";
            input.max = "1000";
            input.step = "0.01";
            input.value = (Number(holiday.multiplier_basis_points) / 100).toFixed(2);
            input.required = true;
            input.setAttribute("aria-label", `${holiday.name} multiplier`);
            const button = document.createElement("button");
            button.className = "btn-secondary";
            button.type = "submit";
            button.textContent = "Save";
            updateForm.append(input, button);
            updateForm.addEventListener("submit", async (event) => {
                event.preventDefault();
                clearError(holidayError);
                button.disabled = true;
                try {
                    await PayrollApi.holidays.updateMultiplier({
                        id: Number(holiday.id),
                        multiplier_basis_points: Math.round(Number(input.value) * 100),
                    });
                    PayrollSession.showNotice("Holiday multiplier updated.", "success");
                } catch (error) {
                    showError(holidayError, error);
                } finally {
                    button.disabled = false;
                }
            });
            actionCell.append(updateForm);
            row.append(actionCell);
            holidayRows.append(row);
        });
    }

    function fillSettings(settings) {
        form.elements.overtime_multiplier_percent.value =
            (Number(settings.overtime_multiplier_basis_points ?? 12500) / 100).toFixed(2);
        form.elements.night_shift_differential_percent.value =
            (Number(settings.night_shift_differential_basis_points ?? 1000) / 100).toFixed(2);
        form.elements.monthly_hours_divisor.value = Number(settings.monthly_hours_divisor ?? 176);
        form.elements.regular_hours_per_day.value = Number(settings.regular_hours_per_day ?? 8);
    }

    async function initialize() {
        try {
            PayrollSession.bindLogout();
            await PayrollSession.requireUser(["admin", "accountant"]);
            const [rules, holidayResult] = await Promise.all([
                PayrollApi.payroll.rules(),
                PayrollApi.holidays.list(),
            ]);
            fillSettings(rules.settings);
            renderTaxBrackets(rules.tax_brackets);
            renderHolidays(holidayResult.holidays);
            app.hidden = false;
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        clearError(formError);
        saveButton.disabled = true;
        const settings = {
            overtime_multiplier_basis_points:
                Math.round(Number(form.elements.overtime_multiplier_percent.value) * 100),
            night_shift_differential_basis_points:
                Math.round(Number(form.elements.night_shift_differential_percent.value) * 100),
            monthly_hours_divisor: Number(form.elements.monthly_hours_divisor.value),
            regular_hours_per_day: Number(form.elements.regular_hours_per_day.value),
        };
        const upperLimits = [...taxBracketRows.querySelectorAll("[data-bracket-upper]")];
        const marginalRates = [...taxBracketRows.querySelectorAll("[data-bracket-rate]")];
        const taxBrackets = upperLimits.map((limit, index) => ({
            upper_bound_php: limit.value === "" ? null : Number(limit.value),
            marginal_rate_basis_points: Math.round(Number(marginalRates[index].value) * 100),
        }));

        try {
            await PayrollApi.payroll.updateRules({
                settings,
                tax_brackets: taxBrackets,
            });
            PayrollSession.showNotice("Payroll rules saved. They will be used for future payroll processing.", "success");
        } catch (error) {
            showError(formError, error);
        } finally {
            saveButton.disabled = false;
        }
    });

    initialize();
})();
