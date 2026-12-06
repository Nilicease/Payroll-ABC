(() => {
    "use strict";

    const app = document.getElementById("dashboardApp");
    const attendanceList = document.getElementById("attendanceOverview");
    const payrollList = document.getElementById("payrollRecords");
    const presentToday = document.getElementById("presentToday");
    const totalEmployees = document.getElementById("totalEmployees");
    const grossPayroll = document.getElementById("grossPayroll");
    const netPayroll = document.getElementById("netPayroll");

    const today = new Date();
    const todayKey = [
        today.getFullYear(),
        String(today.getMonth() + 1).padStart(2, "0"),
        String(today.getDate()).padStart(2, "0"),
    ].join("-");

    function formatPeso(value) {
        return Number(value || 0).toLocaleString("en-PH", {
            style: "currency",
            currency: "PHP",
        });
    }

    function addEmptyState(container, message) {
        const paragraph = document.createElement("p");
        paragraph.className = "empty-state";
        paragraph.textContent = message;
        container.replaceChildren(paragraph);
    }

    function renderBarChart(container, entries, formatter = (value) => String(value)) {
        container.replaceChildren();
        if (entries.length === 0) {
            addEmptyState(container, "No information is available for this chart yet.");
            return;
        }
        const maximum = Math.max(1, ...entries.map((entry) => Number(entry.value) || 0));
        entries.forEach((entry) => {
            const row = document.createElement("div");
            row.className = "bar-chart-row";
            const title = document.createElement("span");
            title.className = "bar-chart-label";
            title.textContent = entry.label;
            const track = document.createElement("span");
            track.className = "bar-chart-track";
            const bar = document.createElement("span");
            bar.className = "bar-chart-bar";
            const value = Number(entry.value) || 0;
            bar.style.width = `${Math.max(value > 0 ? 4 : 0, (value / maximum) * 100)}%`;
            track.append(bar);
            const amount = document.createElement("strong");
            amount.className = "bar-chart-value";
            amount.textContent = formatter(value);
            row.append(title, track, amount);
            container.append(row);
        });
    }

    function displayDepartmentChart(employees, departments) {
        const counts = new Map();
        employees.forEach((employee) => {
            const key = employee.department_id === null ? "" : String(employee.department_id);
            counts.set(key, (counts.get(key) || 0) + 1);
        });
        const entries = departments.map((department) => ({
            label: department.department_name,
            value: counts.get(String(department.id)) || 0,
        }));
        const unassigned = counts.get("") || 0;
        if (unassigned > 0) entries.push({ label: "Unassigned", value: unassigned });
        renderBarChart(document.getElementById("departmentChart"), entries);
    }

    function displayAttendanceChart(records) {
        const monthPrefix = todayKey.slice(0, 7);
        const counts = new Map([
            ["Present", 0],
            ["Late", 0],
            ["Absent", 0],
            ["Overtime", 0],
        ]);
        records.filter((record) => String(record.attendance_date).startsWith(monthPrefix))
            .forEach((record) => {
                const status = counts.has(record.status) ? record.status : "Present";
                counts.set(status, counts.get(status) + 1);
            });
        renderBarChart(
            document.getElementById("attendanceChart"),
            [...counts].map(([label, value]) => ({ label, value }))
        );
    }

    function displayAttendance(records) {
        const todaysRecords = records.filter((record) => record.attendance_date === todayKey);
        const presentCount = todaysRecords.filter((record) => record.status !== "Absent").length;
        presentToday.textContent = String(presentCount);
        attendanceList.replaceChildren();

        if (todaysRecords.length === 0) {
            addEmptyState(attendanceList, "No attendance has been recorded today.");
            return;
        }

        todaysRecords.slice(0, 8).forEach((record) => {
            const item = document.createElement("div");
            item.className = "record-item";
            const name = `${record.first_name || ""} ${record.last_name || ""}`.trim()
                || record.employee_number
                || `Employee #${record.employee_id}`;
            const details = document.createElement("span");
            const status = document.createElement("span");
            details.className = "record-detail";
            details.textContent = `${name} · ${record.time_in || "No clock-in"}`;
            status.className = "badge";
            status.textContent = record.status || "Recorded";
            item.append(details, status);
            attendanceList.appendChild(item);
        });
    }

    function displayPayroll(records) {
        payrollList.replaceChildren();
        if (records.length === 0) {
            grossPayroll.textContent = formatPeso(0);
            netPayroll.textContent = formatPeso(0);
            addEmptyState(payrollList, "No payroll records are available for the latest period.");
            return;
        }

        const gross = records.reduce((sum, record) => sum + Number(record.gross_pay_php || 0), 0);
        const net = records.reduce((sum, record) => sum + Number(record.net_pay_php || 0), 0);
        grossPayroll.textContent = formatPeso(gross);
        netPayroll.textContent = formatPeso(net);

        records.slice(0, 8).forEach((record) => {
            const item = document.createElement("div");
            item.className = "record-item";
            const name = `${record.first_name || ""} ${record.last_name || ""}`.trim()
                || record.employee_number
                || `Employee #${record.employee_id}`;
            const employee = document.createElement("span");
            const amount = document.createElement("span");
            employee.className = "record-name";
            employee.textContent = name;
            amount.className = "record-amount";
            amount.textContent = formatPeso(record.net_pay_php);
            item.append(employee, amount);
            payrollList.appendChild(item);
        });
    }

    async function loadDashboard(user) {
        const [employeeResult, attendanceResult, departmentResult] = await Promise.all([
            PayrollApi.employees.list(),
            PayrollApi.attendance.list(),
            PayrollApi.organization.departments(),
        ]);
        totalEmployees.textContent = String(employeeResult.employees.length);
        displayAttendance(attendanceResult.attendance);
        displayDepartmentChart(employeeResult.employees, departmentResult.departments || []);
        displayAttendanceChart(attendanceResult.attendance);

        if (!["admin", "hr", "accountant"].includes(user.role)) return;

        const periodResult = await PayrollApi.payroll.listPeriods();
        const periods = periodResult.periods || [];
        const pending = periods.find((item) => String(item.status).toLowerCase() === "pending");
        const finalized = periods.find((item) =>
            ["processed", "approved", "released"].includes(String(item.status).toLowerCase())
        );
        const candidates = [...new Set([pending, finalized].filter(Boolean))];

        for (const period of candidates) {
            const register = await PayrollApi.payroll.register(period.id);
            if (register.records.length > 0) {
                displayPayroll(register.records);
                return;
            }
        }

        displayPayroll([]);
    }

    async function initialize() {
        try {
            const user = await PayrollSession.requireUser(PayrollApi.auth.dashboardRoles);
            PayrollSession.bindLogout();
            app.hidden = false;
            await loadDashboard(user);
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    initialize();
})();
