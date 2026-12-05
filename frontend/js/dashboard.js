
"use strict";

// Get dashboard HTML elements.
const totalEmployeesElement = document.getElementById("totalEmployees");
const presentTodayElement = document.getElementById("presentToday");
const grossPayrollElement = document.getElementById("grossPayroll");
const netPayrollElement = document.getElementById("netPayroll");

const attendanceOverviewElement = document.getElementById("attendanceOverview");
const payrollRecordsElement = document.getElementById("payrollRecords");
const dashboardAppElement = document.getElementById("dashboardApp");
const authMessageElement = document.getElementById("authMessage");
const logoutLink = document.getElementById("logoutLink");

// Get today's date.
function getTodayDate() {
    const today = new Date();

    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, "0");
    const day = String(today.getDate()).padStart(2, "0");

    return `${year}-${month}-${day}`;
}

// Format amounts as Philippine pesos.
function formatPeso(amount) {
    return Number(amount || 0).toLocaleString("en-PH", {
        style: "currency",
        currency: "PHP"
    });
}

// Load all dashboard information.
async function loadDashboard(user) {
    try {
        // Get employees and attendance.
        const [employeeResult, attendanceResult] = await Promise.all([
            PayrollApi.employees.list(),
            PayrollApi.attendance.list()
        ]);

        const employees = employeeResult.employees || [];
        const attendance = attendanceResult.attendance || [];

        // Display total employees.
        totalEmployeesElement.textContent = employees.length;

        // Get today's attendance.
        const today = getTodayDate();

        const todayAttendance = attendance.filter(record =>
            record.attendance_date === today
        );

        const presentCount = todayAttendance.filter(record =>
            record.status !== "Absent"
        ).length;

        presentTodayElement.textContent = presentCount;

        displayAttendance(todayAttendance);

        if (user.role === "manager") {
            grossPayrollElement.textContent = "Restricted";
            netPayrollElement.textContent = "Restricted";
            payrollRecordsElement.textContent =
                "Payroll details are restricted for your role.";
            return;
        }

        // Get payroll periods.
        const periodResult = await PayrollApi.payroll.listPeriods();
        const periods = periodResult.periods || [];

        // Find the newest period with processed payroll records.
        const processedPeriod = periods.find(period =>
            ["Processed", "Approved", "Released"].includes(period.status)
        );

        if (processedPeriod) {
            const registerResult = await PayrollApi.payroll.register(
                processedPeriod.id
            );

            const records = registerResult.records || [];

            const grossTotal = records.reduce((total, record) =>
                total + Number(record.gross_pay_php || 0), 0
            );

            const netTotal = records.reduce((total, record) =>
                total + Number(record.net_pay_php || 0), 0
            );

            grossPayrollElement.textContent = formatPeso(grossTotal);
            netPayrollElement.textContent = formatPeso(netTotal);

            displayPayroll(records);
        } else {
            grossPayrollElement.textContent = "₱0.00";
            netPayrollElement.textContent = "₱0.00";

            payrollRecordsElement.textContent =
                "No processed payroll records found.";
        }

    } catch (error) {
        console.error("Dashboard loading error:", error);

        if (error.httpStatus === 401) {
            window.location.replace("index.html");
            return;
        }

        attendanceOverviewElement.textContent =
            "Unable to load attendance information.";

        payrollRecordsElement.textContent =
            "Unable to load payroll information.";
    }
}

function showAuthMessage(message) {
    authMessageElement.textContent = message;
    authMessageElement.hidden = false;
}

async function initializeDashboard() {
    try {
        const user = await PayrollApi.auth.requireDashboardAccess();
        dashboardAppElement.hidden = false;
        await loadDashboard(user);
    } catch (error) {
        if (error.httpStatus === 401) {
            window.location.replace("index.html");
            return;
        }
        showAuthMessage(error.message);
    }
}

logoutLink.addEventListener("click", async (event) => {
    event.preventDefault();
    try {
        await PayrollApi.auth.logout();
        window.location.replace("index.html");
    } catch (error) {
        showAuthMessage(`Unable to sign out: ${error.message}`);
    }
});

// Display attendance records.
function displayAttendance(records) {
    attendanceOverviewElement.innerHTML = "";

    if (records.length === 0) {
        attendanceOverviewElement.textContent =
            "No attendance records found for today.";
        return;
    }

    records.forEach(record => {
        const item = document.createElement("p");

        const name =
            `${record.first_name || ""} ${record.last_name || ""}`.trim();

        item.textContent =
            `${name || record.employee_number || "Employee"} — ${record.status}`;

        attendanceOverviewElement.appendChild(item);
    });
}

// Display payroll records.
function displayPayroll(records) {
    payrollRecordsElement.innerHTML = "";

    if (records.length === 0) {
        payrollRecordsElement.textContent =
            "No payroll records found.";
        return;
    }

    records.forEach(record => {
        const item = document.createElement("p");

        const name =
            `${record.first_name || ""} ${record.last_name || ""}`.trim();

        item.textContent =
            `${name || record.employee_number || "Employee"} — Net Pay: ${formatPeso(record.net_pay_php)}`;

        payrollRecordsElement.appendChild(item);
    });
}

initializeDashboard();
