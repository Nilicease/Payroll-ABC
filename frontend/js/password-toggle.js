(() => {
    "use strict";

    document.querySelectorAll('.password-input-control > input[type="password"]').forEach((input) => {
        const control = input.parentElement;
        const toggle = document.createElement("button");
        toggle.className = "password-visibility-toggle";
        toggle.type = "button";
        toggle.textContent = "Show";
        toggle.setAttribute("aria-label", "Show password");
        toggle.setAttribute("aria-pressed", "false");
        toggle.addEventListener("click", () => {
            const showPassword = input.type === "password";
            input.type = showPassword ? "text" : "password";
            toggle.textContent = showPassword ? "Hide" : "Show";
            toggle.setAttribute("aria-label", `${showPassword ? "Hide" : "Show"} password`);
            toggle.setAttribute("aria-pressed", String(showPassword));
            input.focus();
        });
        control.append(toggle);
    });
})();
