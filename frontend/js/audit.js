(() => {
    "use strict";

    const app = document.getElementById("auditApp");
    const ui = window.PayrollOperationsUI;
    const rows = document.getElementById("auditRows");
    const search = document.getElementById("auditSearch");
    const actionFilter = document.getElementById("auditActionFilter");
    const fromDate = document.getElementById("auditFromDate");
    const toDate = document.getElementById("auditToDate");
    let entries = [];

    function render() {
        const query = search.value.trim().toLowerCase();
        const action = actionFilter.value;
        const from = fromDate.value;
        const to = toDate.value;
        const filtered = entries.filter((entry) => {
            const date = String(entry.created_at || "").slice(0, 10);
            const details = ui.formatAuditDetails(entry.details);
            const searchable = [
                entry.user_email,
                entry.user_id,
                entry.action,
                entry.entity,
                entry.entity_id,
                details,
            ].join(" ").toLowerCase();
            return (!query || searchable.includes(query))
                && (!action || entry.action === action)
                && (!from || date >= from)
                && (!to || date <= to);
        });

        ui.renderRows(
            rows,
            filtered.map((entry) => [
                entry.created_at,
                entry.user_email || entry.user_id,
                entry.action,
                `${entry.entity} #${entry.entity_id}`,
                ui.formatAuditDetails(entry.details),
            ]),
            "No audit entries match these filters.",
            5
        );
    }

    async function initialize() {
        PayrollSession.bindLogout();
        try {
            await PayrollSession.requireUser(["admin"]);
            app.hidden = false;
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
            return;
        }

        ui.renderLoadingRows(rows, 5);
        try {
            const result = await PayrollApi.audit.list();
            entries = result.audit || [];
            const actions = [...new Set(entries.map((entry) => entry.action).filter(Boolean))].sort();
            actions.forEach((action) => {
                actionFilter.add(new Option(action, action));
            });
            render();
        } catch (error) {
            ui.renderRows(rows, [], "Audit history couldn't be loaded.", 5);
            ui.error("auditError", error);
        }
    }

    [search, actionFilter, fromDate, toDate].forEach((control) => {
        control.addEventListener("input", render);
        control.addEventListener("change", render);
    });
    document.getElementById("clearAuditFilters").addEventListener("click", () => {
        search.value = "";
        actionFilter.value = "";
        fromDate.value = "";
        toDate.value = "";
        window.PayrollSelects.refresh();
        render();
    });

    initialize();
})();
