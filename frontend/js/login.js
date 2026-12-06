(() => {
    "use strict";

    const form = document.getElementById("loginForm");
    const emailInput = document.getElementById("email");
    const passwordInput = document.getElementById("password");
    const submitButton = document.getElementById("loginSubmit");
    const message = document.getElementById("loginMessage");

    function showMessage(text, type = "error") {
        message.textContent = text;
        message.dataset.type = type;
        message.hidden = false;
    }

    function destinationFor(user) {
        if (user.role === "admin") return "dashboard.html";
        if (user.role === "employee") return "payslip.html";
        if (PayrollSession.payrollRoles.includes(user.role)) return "operations.html";
        return null;
    }

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.hidden = true;
        submitButton.disabled = true;

        try {
            const user = await PayrollApi.auth.login({
                email: emailInput.value.trim(),
                password: passwordInput.value,
            });
            const destination = destinationFor(user);
            if (!destination) {
                await PayrollApi.auth.logout();
                showMessage("This account does not have access to the payroll application.");
                return;
            }
            window.location.replace(destination);
        } catch (error) {
            showMessage(PayrollSession.friendlyError(error));
            passwordInput.value = "";
            passwordInput.focus();
        } finally {
            submitButton.disabled = false;
        }
    });

    async function redirectExistingSession() {
        try {
            const user = await PayrollApi.auth.whoAmI();
            const destination = destinationFor(user);
            if (destination) {
                window.location.replace(destination);
            } else {
                await PayrollApi.auth.logout();
                showMessage("This account does not have access to the payroll application.");
            }
        } catch (error) {
            if (error.httpStatus !== 401) {
                showMessage(PayrollSession.friendlyError(error));
            }
        }
    }

    redirectExistingSession();
})();
