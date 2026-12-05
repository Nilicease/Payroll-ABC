(() => {
    "use strict";

    const baseUrl = (window.PAYROLL_API_BASE_URL || "http://127.0.0.1:8000").replace(/\/+$/, "");
    const dashboardRoles = Object.freeze(["admin", "hr", "manager", "accountant"]);

    async function request(path, { method = "GET", body } = {}) {
        const options = {
            method,
            credentials: "include",
            headers: {
                Accept: "application/json",
            },
        };

        if (body !== undefined) {
            options.headers["Content-Type"] = "application/json";
            options.body = JSON.stringify(body);
        }

        const response = await fetch(`${baseUrl}${path}`, options);
        let result;

        try {
            result = await response.json();
        } catch {
            const error = new Error(`The API returned an invalid JSON response (${response.status}).`);
            error.httpStatus = response.status;
            throw error;
        }

        if (!response.ok || result.status !== "success") {
            const error = new Error(result.message || `API request failed (${response.status}).`);
            error.httpStatus = response.status;
            error.payload = result;
            throw error;
        }

        return result.data;
    }

    function queryString(values) {
        const query = new URLSearchParams();
        for (const [key, value] of Object.entries(values)) {
            if (value !== undefined && value !== null && value !== "") {
                query.set(key, String(value));
            }
        }
        const serialized = query.toString();
        return serialized ? `?${serialized}` : "";
    }

    function post(path, body) {
        return request(path, { method: "POST", body });
    }

    async function requireDashboardAccess() {
        const user = await request("/whoami");
        if (!dashboardRoles.includes(user.role)) {
            const error = new Error("Your account does not have access to the dashboard.");
            error.httpStatus = 403;
            throw error;
        }
        return user;
    }

    window.PayrollApi = Object.freeze({
        request,

        auth: {
            dashboardRoles,
            login: (credentials) => post("/login", credentials),
            logout: () => request("/logout", { method: "POST" }),
            whoAmI: () => request("/whoami"),
            requireDashboardAccess,
        },

        users: {
            list: () => request("/users"),
            create: (user) => post("/users", user),
            setStatus: (change) => post("/users/status", change),
        },

        employees: {
            list: ({ search } = {}) => request(`/employees${queryString({ search })}`),
            create: (employee) => post("/employees", employee),
            setStatus: (change) => post("/employees/status", change),
        },

        attendance: {
            record: (attendance) => post("/attendance", attendance),
            list: ({ employeeId } = {}) =>
                request(`/attendance${queryString({ employee_id: employeeId })}`),
        },

        payroll: {
            createPeriod: (period) => post("/payroll/periods", period),
            listPeriods: () => request("/payroll/periods"),
            process: (periodId) => post("/payroll/process", { period_id: periodId }),
            register: (periodId) =>
                request(`/payroll/register${queryString({ period_id: periodId })}`),
            approve: (periodId) => post("/payroll/approve", { period_id: periodId }),
            release: (periodId) => post("/payroll/release", { period_id: periodId }),
        },

        payslips: {
            get: ({ employeeId, periodId }) =>
                request(`/payslip${queryString({
                    employee_id: employeeId,
                    period_id: periodId,
                })}`),
        },

        reports: {
            remittance: (periodId) =>
                request(`/reports/remittance${queryString({ period_id: periodId })}`),
            attendance: ({ startDate, endDate } = {}) =>
                request(`/reports/attendance${queryString({
                    start_date: startDate,
                    end_date: endDate,
                })}`),
            departmentCost: (periodId) =>
                request(`/reports/department-cost${queryString({ period_id: periodId })}`),
        },

        audit: {
            list: () => request("/audit"),
        },

        holidays: {
            list: () => request("/holidays"),
            create: (holiday) => post("/holidays", holiday),
        },
    });
})();
