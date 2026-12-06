(() => {
    "use strict";

    function render(root = document) {
        if (window.lucide && typeof window.lucide.createIcons === "function") {
            window.lucide.createIcons({ root });
        }
    }

    window.PayrollIcons = Object.freeze({ render });
    render();
})();
