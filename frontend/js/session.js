(() => {
    "use strict";

    document.addEventListener("submit", (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && form.dataset.nativeSubmit !== "true") {
            event.preventDefault();
        }
    }, true);

    const payrollRoles = Object.freeze(["admin", "hr", "manager", "accountant"]);
    const employeeManagementRoles = Object.freeze(["admin", "hr"]);
    const payslipRoles = Object.freeze(["admin", "accountant", "employee"]);

    function updateIdentity(user) {
        document.querySelectorAll("[data-roles]").forEach((element) => {
            const roles = element.dataset.roles.split(",").map((role) => role.trim());
            element.hidden = !roles.includes(user.role);
        });
        document.querySelectorAll("[data-user-email]").forEach((element) => {
            element.textContent = user.email || "";
        });
        document.querySelectorAll("[data-user-role]").forEach((element) => {
            element.textContent = (user.role || "").replaceAll("_", " ");
        });
        document.querySelectorAll("[data-user-initials]").forEach((element) => {
            const name = (user.email || "?").split("@")[0];
            element.textContent = name.slice(0, 2).toUpperCase();
        });
    }

    async function requireUser(allowedRoles) {
        const user = await PayrollApi.auth.whoAmI();
        if (allowedRoles && !allowedRoles.includes(user.role)) {
            const error = new Error("Your account is not authorized to view this page.");
            error.httpStatus = 403;
            throw error;
        }
        updateIdentity(user);
        return user;
    }

    function showNotice(message, type = "error") {
        const dialog = document.createElement("dialog");
        const isSuccess = type === "success";
        dialog.className = `modal modal-confirm${isSuccess ? " modal-notice-success" : ""}`;
        dialog.setAttribute("aria-label", type === "success" ? "Update complete" : "Message");
        const card = document.createElement("div");
        card.className = "modal-card";
        const header = document.createElement("header");
        header.className = "modal-header";
        const title = document.createElement("div");
        if (isSuccess) {
            title.className = "modal-success-title";
            const icon = document.createElement("span");
            icon.className = "modal-success-icon";
            icon.setAttribute("aria-hidden", "true");
            const checkmark = document.createElement("i");
            checkmark.className = "icon";
            checkmark.dataset.lucide = "circle-check";
            icon.append(checkmark);
            title.append(icon);
        }
        const heading = document.createElement("h2");
        heading.textContent = isSuccess ? "Changes saved" : "Please check";
        const close = document.createElement("button");
        close.className = "btn-icon";
        close.type = "button";
        close.setAttribute("aria-label", "Close message");
        const closeIcon = document.createElement("i");
        closeIcon.className = "icon";
        closeIcon.dataset.lucide = "x";
        close.append(closeIcon);
        const copy = document.createElement("p");
        copy.className = "modal-copy";
        copy.textContent = message;
        const actions = document.createElement("div");
        actions.className = "form-actions";
        const done = document.createElement("button");
        done.className = "btn-primary";
        done.type = "button";
        done.textContent = isSuccess ? "Done" : "Okay";
        actions.append(done);
        title.append(heading);
        header.append(title, close);
        card.append(header, copy, actions);
        dialog.append(card);
        document.body.append(dialog);
        window.PayrollIcons?.render(dialog);
        const dismiss = () => {
            if (dialog.open) dialog.close();
            dialog.remove();
        };
        close.addEventListener("click", dismiss);
        done.addEventListener("click", dismiss);
        dialog.addEventListener("click", (event) => {
            if (event.target === dialog) dismiss();
        });
        dialog.addEventListener("close", () => dialog.remove(), { once: true });
        dialog.showModal();
    }

    function confirm(message, options = {}) {
        return new Promise((resolve) => {
            const dialog = document.createElement("dialog");
            dialog.className = "modal modal-confirm";
            dialog.setAttribute("aria-label", options.title || "Confirm action");
            const card = document.createElement("div");
            card.className = "modal-card";
            const header = document.createElement("header");
            header.className = "modal-header";
            const heading = document.createElement("h2");
            heading.textContent = options.title || "Please confirm";
            const copy = document.createElement("p");
            copy.className = "modal-copy";
            copy.textContent = message;
            const actions = document.createElement("div");
            actions.className = "form-actions";
            const cancel = document.createElement("button");
            cancel.className = "btn-secondary";
            cancel.type = "button";
            cancel.textContent = "Cancel";
            const accept = document.createElement("button");
            accept.className = options.danger ? "btn-danger" : "btn-primary";
            accept.type = "button";
            accept.textContent = options.confirmLabel || "Continue";
            actions.append(cancel, accept);
            header.append(heading);
            card.append(header, copy, actions);
            dialog.append(card);
            document.body.append(dialog);
            let result = false;
            const finish = (confirmed) => {
                result = confirmed;
                if (dialog.open) dialog.close();
            };
            cancel.addEventListener("click", () => finish(false));
            accept.addEventListener("click", () => finish(true));
            dialog.addEventListener("cancel", (event) => {
                event.preventDefault();
                finish(false);
            });
            dialog.addEventListener("click", (event) => {
                if (event.target === dialog) finish(false);
            });
            dialog.addEventListener("close", () => {
                dialog.remove();
                resolve(result);
            }, { once: true });
            dialog.showModal();
            (options.danger ? cancel : accept).focus();
        });
    }

    function friendlyError(error) {
        const message = String(error?.payload?.message || error?.message || "");
        const normalized = message.toLowerCase();

        if (normalized.includes("no payslip available")) {
            return "No saved payslip was found for this employee and pay period. Check your selection and confirm payroll has been processed.";
        }
        if (normalized.includes("no payslips are available")) {
            return "There are no saved payslips for this pay period yet. Process payroll first, then try again.";
        }
        if (normalized.includes("no employee record is linked to this account")) {
            return "This employee login isn't linked to an employee record. Ask an administrator to link it using your EMP number.";
        }
        if (normalized.includes("invalid email or password")) {
            return "The email or password is incorrect. Check your details and try again.";
        }
        if (normalized.includes("current password is incorrect")) {
            return "Your current password is incorrect. Please try again.";
        }
        if (normalized.includes("new passwords do not match")) {
            return "The new passwords don't match.";
        }
        if (normalized.includes("cannot deactivate your own account")) {
            return "You can't deactivate the account you're currently using.";
        }
        if (normalized.includes("at least one active administrator")) {
            return "Keep at least one active administrator account.";
        }
        if (normalized.includes("incomplete or invalid employee data")) {
            return "Check the required employee details, hire date, and pay information.";
        }
        if (normalized.includes("invalid payroll period")) {
            return "Check the period name, dates, and pay schedule.";
        }
        if (normalized.includes("released payroll periods are locked")) {
            return "This pay period has already been released and can no longer be changed.";
        }
        if (normalized.includes("only approved payroll periods can be released")) {
            return "Approve this pay period before releasing it.";
        }
        if (normalized.includes("already exists") || normalized.includes("email already exists")) {
            return "That name or email is already in use. Choose a different one.";
        }
        if (error?.name === "TypeError" || normalized.includes("failed to fetch")) {
            return "We couldn't connect. Check your connection and try again.";
        }
        if (error?.httpStatus >= 500) {
            return "Something went wrong while saving your changes. Please try again.";
        }
        if (error?.httpStatus === 401) {
            return "Your sign-in has ended. Please sign in again.";
        }
        if (error?.httpStatus === 403 || normalized.includes("not permitted") || normalized.includes("not authorized")) {
            return "You don't have permission to do that.";
        }
        if (error?.httpStatus === 404) {
            return "We couldn't find that record. Check your selection and try again.";
        }
        if (
            !message
            || /(?:\bapi\b|\bhttp\b|\bsql\b|database|endpoint|internal error|request failed|invalid json|\b[a-z]+_id\b|incomplete or invalid|invalid .* data)/i.test(message)
        ) {
            return "We couldn't complete that. Check your information and try again.";
        }
        return message;
    }

    function handleAuthError(error) {
        if (error.httpStatus === 401) {
            window.location.replace("index.html");
            return "Your session has expired. Redirecting to sign in.";
        }
        return friendlyError(error);
    }

    function bindLogout() {
        document.querySelectorAll("[data-logout]").forEach((link) => {
            link.addEventListener("click", async (event) => {
                event.preventDefault();
                link.setAttribute("aria-disabled", "true");
                try {
                    await PayrollApi.auth.logout();
                    window.location.replace("index.html");
                } catch (error) {
                    link.removeAttribute("aria-disabled");
                    showNotice(handleAuthError(error));
                }
            });
        });
    }

    window.PayrollSession = Object.freeze({
        payrollRoles,
        employeeManagementRoles,
        payslipRoles,
        requireUser,
        updateIdentity,
        showNotice,
        confirm,
        friendlyError,
        handleAuthError,
        bindLogout,
    });
})();
