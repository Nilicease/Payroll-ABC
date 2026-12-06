(() => {
    "use strict";

    const form = document.getElementById("changePasswordForm");
    const profileForm = document.getElementById("profileDetailsForm");

    function showProfile(profile) {
        profileForm.elements.email.value = profile.email || "";
        document.getElementById("profileEmail").textContent = profile.email || "—";
        document.getElementById("profileRole").textContent = profile.role || "—";
        if (profile.employee_id !== null && profile.employee_id !== undefined) {
            document.getElementById("employeeProfileFields").hidden = false;
            profileForm.elements.first_name.value = profile.first_name || "";
            profileForm.elements.middle_name.value = profile.middle_name || "";
            profileForm.elements.last_name.value = profile.last_name || "";
            profileForm.elements.phone.value = profile.phone || "";
            profileForm.elements.sex.value = profile.sex || "unspecified";
            profileForm.elements.birthday.value = profile.birthday || "";
            profileForm.elements.civil_status.value = profile.civil_status || "single";
            window.PayrollSelects.refresh(profileForm);
        }
    }

    async function initialize() {
        try {
            const user = await PayrollSession.requireUser();
            document.querySelector(".profile-layout").classList.toggle(
                "profile-layout-password-only",
                user.role !== "admin"
            );
            const result = await PayrollApi.profile.get();
            const profile = result.profile;
            PayrollSession.bindLogout();
            showProfile(profile);
            document.getElementById("profileApp").hidden = false;
            PayrollIcons.render();
        } catch (error) {
            PayrollSession.showNotice(PayrollSession.handleAuthError(error));
        }
    }

    profileForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        const errorElement = document.getElementById("profileDetailsError");
        const submit = profileForm.querySelector('button[type="submit"]');
        errorElement.textContent = "";
        errorElement.hidden = true;
        submit.disabled = true;
        try {
            const result = await PayrollApi.profile.update(
                Object.fromEntries(new FormData(profileForm).entries())
            );
            showProfile(result.profile);
            PayrollSession.updateIdentity(result.profile);
            PayrollSession.showNotice("Your personal details have been updated.", "success");
        } catch (error) {
            errorElement.textContent = PayrollSession.handleAuthError(error);
            errorElement.hidden = false;
        } finally {
            submit.disabled = false;
        }
    });

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        const errorElement = document.getElementById("changePasswordError");
        const submit = form.querySelector('button[type="submit"]');
        errorElement.textContent = "";
        errorElement.hidden = true;
        if (form.elements.new_password.value !== form.elements.new_password_confirmation.value) {
            errorElement.textContent = "The new passwords don't match.";
            errorElement.hidden = false;
            return;
        }

        submit.disabled = true;
        try {
            await PayrollApi.auth.changePassword(Object.fromEntries(new FormData(form).entries()));
            form.reset();
            PayrollSession.showNotice("Your password has been changed.", "success");
        } catch (error) {
            errorElement.textContent = PayrollSession.friendlyError(error);
            errorElement.hidden = false;
        } finally {
            submit.disabled = false;
        }
    });

    initialize();
})();
