(() => {
    "use strict";

    const baseUrl = "http://127.0.0.1:8000";
    const dashboardRoles = Object.freeze(["admin"]);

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
            changePassword: (change) => post("/change-password", change),
            whoAmI: () => request("/whoami"),
            requireDashboardAccess,
        },

        profile: {
            get: () => request("/profile"),
            update: (profile) => post("/profile", profile),
        },

        users: {
            list: () => request("/users"),
            availableEmployees: () => request("/users/available-employees"),
            unlinkedEmployees: () => request("/users/unlinked-employees"),
            create: (user) => post("/users", user),
            linkEmployee: (link) => post("/users/link-employee", link),
            setStatus: (change) => post("/users/status", change),
        },

        employees: {
            list: ({ search } = {}) => request(`/employees${queryString({ search })}`),
            create: (employee) => post("/employees", employee),
            update: (employee) => post("/employees/update", employee),
            setStatus: (change) => post("/employees/status", change),
            updateCompensation: (change) => post("/employees/compensation", change),
        },

        organization: {
            departments: () => request("/departments"),
            createDepartment: (department) => post("/departments", department),
            updateDepartment: (department) => post("/departments/update", department),
            positions: () => request("/positions"),
            createPosition: (position) => post("/positions", position),
            updatePosition: (position) => post("/positions/update", position),
        },

        attendance: {
            record: (attendance) => post("/attendance", attendance),
            list: ({ employeeId } = {}) =>
                request(`/attendance${queryString({ employee_id: employeeId })}`),
            types: () => request("/attendance-types"),
            manageTypes: () => request("/attendance-types/manage"),
            createType: (type) => post("/attendance-types", type),
            updateType: (type) => post("/attendance-types/update", type),
            deleteType: (id) => post("/attendance-types/delete", { id }),
        },

        payroll: {
            createPeriod: (period) => post("/payroll/periods", period),
            listPeriods: () => request("/payroll/periods"),
            deletePeriod: (periodId) => post("/payroll/periods/delete", { period_id: periodId }),
            rules: () => request("/payroll/rules"),
            updateRules: (rules) => post("/payroll/rules", rules),
            deductions: () => request("/payroll/deductions"),
            createDeduction: (deduction) => post("/payroll/deductions", deduction),
            updateDeduction: (deduction) => post("/payroll/deductions/update", deduction),
            deleteDeduction: (id) => post("/payroll/deductions/delete", { id }),
            process: (periodId) => post("/payroll/process", { period_id: periodId }),
            reprocess: (periodId) => post("/payroll/reprocess", { period_id: periodId }),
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
            getAll: (periodId) =>
                request(`/payslips${queryString({ period_id: periodId })}`),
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
            update: (holiday) => post("/holidays/update", holiday),
            delete: (id) => post("/holidays/delete", { id }),
            updateMultiplier: (change) => post("/holidays/multiplier", change),
        },
    });
})();
