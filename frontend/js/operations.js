(() => {
    "use strict";

    const pageRoles = PayrollSession.payrollRoles;
    const app = document.getElementById("operationsApp");

    function setupTabs(user) {
        const tabs = [...document.querySelectorAll("[data-tab]")];
        const panels = [...document.querySelectorAll(".tab-panel")];
        const availableTabs = tabs.filter((tab) =>
            !tab.dataset.roles || tab.dataset.roles.split(",").includes(user.role)
        );
        const activeTab = availableTabs[0];
        tabs.forEach((tab) => {
            const available = availableTabs.includes(tab);
            tab.hidden = !available;
            tab.classList.toggle("is-active", tab === activeTab);
            tab.setAttribute("aria-selected", String(tab === activeTab));
            tab.addEventListener("click", () => {
                tabs.forEach((item) => {
                    const selected = item === tab;
                    item.classList.toggle("is-active", selected);
                    item.setAttribute("aria-selected", String(selected));
                });
                panels.forEach((panel) => {
                    const permitted = !panel.dataset.roles || panel.dataset.roles.split(",").includes(user.role);
                    panel.hidden = !permitted || panel.id !== tab.dataset.tab;
                });
                if (window.lucide) window.lucide.createIcons();
            });
        });
        panels.forEach((panel) => {
            const permitted = !panel.dataset.roles || panel.dataset.roles.split(",").includes(user.role);
            panel.hidden = !permitted || !activeTab || panel.id !== activeTab.dataset.tab;
        });
    }

    async function init() {
        PayrollSession.bindLogout();
        try {
            const user = await PayrollSession.requireUser(pageRoles);
            app.hidden = false;
            setupTabs(user);
            await Promise.all([
                ...(user.role === "accountant" ? [] : [PayrollOperations.initAttendance()]),
                PayrollOperations.initPayroll(user),
                PayrollOperations.initReports(user),
                PayrollOperations.initAdministration(user),
            ]);
            if (window.lucide) window.lucide.createIcons();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    init();
})();
