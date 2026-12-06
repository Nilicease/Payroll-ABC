(() => {
    "use strict";

    let activePopover = null;
    let activeInput = null;
    let visibleMonth = null;

    function today() {
        return formatDate(new Date());
    }

    function formatDate(date) {
        return [
            date.getFullYear(),
            String(date.getMonth() + 1).padStart(2, "0"),
            String(date.getDate()).padStart(2, "0"),
        ].join("-");
    }

    function closePicker() {
        activePopover?.remove();
        activePopover = null;
        if (activeInput) activeInput.setAttribute("aria-expanded", "false");
        activeInput = null;
        visibleMonth = null;
    }

    function openPicker(input) {
        closePicker();
        activeInput = input;
        const now = new Date();
        if (input.type === "date") {
            const selected = /^\d{4}-\d{2}-\d{2}$/.test(input.value)
                ? new Date(`${input.value}T12:00:00`)
                : now;
            visibleMonth = new Date(selected.getFullYear(), selected.getMonth(), 1);
        }
        const popover = document.createElement("section");
        popover.className = `input-picker-popover ${input.type}-picker`;
        popover.setAttribute("role", "dialog");
        popover.setAttribute("aria-label", input.type === "date" ? "Choose a date" : "Choose a time");
        popover.addEventListener("click", (event) => event.stopPropagation());
        activePopover = popover;
        input.setAttribute("aria-haspopup", "dialog");
        input.setAttribute("aria-expanded", "true");
        (input.closest("dialog") || document.body).append(popover);
        input.type === "date" ? renderCalendar(input, popover) : renderTime(input, popover);
        positionPopover(input, popover);
    }

    function positionPopover(input, popover) {
        const rect = input.getBoundingClientRect();
        const width = Math.min(320, window.innerWidth - 24);
        const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
        const estimatedHeight = popover.offsetHeight || 340;
        const top = rect.bottom + estimatedHeight > window.innerHeight - 12
            ? Math.max(12, rect.top - estimatedHeight - 8)
            : rect.bottom + 8;
        popover.style.left = `${left}px`;
        popover.style.top = `${top}px`;
    }

    function makeButton(label, className, action, ariaLabel = label) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = className;
        button.textContent = label;
        button.setAttribute("aria-label", ariaLabel);
        button.addEventListener("click", action);
        return button;
    }

    function setInputValue(input, value) {
        input.value = value;
        input.dispatchEvent(new Event("input", { bubbles: true }));
        input.dispatchEvent(new Event("change", { bubbles: true }));
        closePicker();
        input.focus();
    }

    function renderCalendar(input, popover) {
        popover.replaceChildren();
        const heading = document.createElement("header");
        heading.className = "picker-heading";
        const title = document.createElement("strong");
        title.textContent = visibleMonth.toLocaleDateString(undefined, {
            month: "long",
            year: "numeric",
        });
        const navigation = document.createElement("div");
        navigation.className = "picker-navigation";
        navigation.append(
            makeButton("‹", "picker-nav-button", () => {
                visibleMonth.setMonth(visibleMonth.getMonth() - 1);
                renderCalendar(input, popover);
                positionPopover(input, popover);
            }, "Previous month"),
            makeButton("›", "picker-nav-button", () => {
                visibleMonth.setMonth(visibleMonth.getMonth() + 1);
                renderCalendar(input, popover);
                positionPopover(input, popover);
            }, "Next month"),
        );
        heading.append(title, navigation);

        const grid = document.createElement("div");
        grid.className = "calendar-grid";
        grid.setAttribute("role", "grid");
        ["S", "M", "T", "W", "T", "F", "S"].forEach((day, index) => {
            const label = document.createElement("span");
            label.className = "calendar-weekday";
            label.textContent = day;
            label.setAttribute("aria-label", ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"][index]);
            grid.append(label);
        });
        const offset = visibleMonth.getDay();
        const days = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth() + 1, 0).getDate();
        for (let blank = 0; blank < offset; blank++) {
            const empty = document.createElement("span");
            empty.className = "calendar-empty";
            grid.append(empty);
        }
        for (let day = 1; day <= days; day++) {
            const date = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), day);
            const value = formatDate(date);
            const button = makeButton(String(day), "calendar-day", () => setInputValue(input, value));
            button.setAttribute("role", "gridcell");
            button.setAttribute("aria-pressed", String(input.value === value));
            if (input.value === value) button.classList.add("is-selected");
            if (value === today()) button.classList.add("is-today");
            button.addEventListener("keydown", (event) => {
                if (!["ArrowLeft", "ArrowRight", "ArrowUp", "ArrowDown"].includes(event.key)) return;
                event.preventDefault();
                const delta = event.key === "ArrowLeft" ? -1
                    : event.key === "ArrowRight" ? 1
                        : event.key === "ArrowUp" ? -7 : 7;
                const next = new Date(date);
                next.setDate(next.getDate() + delta);
                if (next.getMonth() !== visibleMonth.getMonth()) {
                    visibleMonth = new Date(next.getFullYear(), next.getMonth(), 1);
                    renderCalendar(input, popover);
                    positionPopover(input, popover);
                }
                const nextButton = [...popover.querySelectorAll(".calendar-day")]
                    .find((item) => item.textContent === String(next.getDate()));
                nextButton?.focus();
            });
            grid.append(button);
        }

        const footer = document.createElement("footer");
        footer.className = "picker-footer";
        footer.append(
            makeButton("Clear", "picker-text-button", () => setInputValue(input, "")),
            makeButton("Today", "picker-primary-button", () => setInputValue(input, today())),
        );
        popover.append(heading, grid, footer);
    }

    function renderTime(input, popover) {
        popover.replaceChildren();
        const title = document.createElement("strong");
        title.className = "picker-time-title";
        title.textContent = "Choose a time";

        const now = new Date();
        const [currentHour, currentMinute] = /^\d{2}:\d{2}$/.test(input.value)
            ? input.value.split(":").map(Number)
            : [now.getHours(), now.getMinutes()];
        const controls = document.createElement("div");
        controls.className = "time-picker-controls";
        const hourLabel = document.createElement("div");
        hourLabel.className = "time-picker-field";
        hourLabel.textContent = "Hour";
        const hourSelect = document.createElement("select");
        hourSelect.setAttribute("aria-label", "Hour");
        for (let hour = 0; hour < 24; hour++) {
            const option = new Option(String(hour).padStart(2, "0"), String(hour).padStart(2, "0"));
            hourSelect.add(option);
        }
        hourSelect.value = String(currentHour).padStart(2, "0");
        const minuteLabel = document.createElement("div");
        minuteLabel.className = "time-picker-field";
        minuteLabel.textContent = "Minute";
        const minuteSelect = document.createElement("select");
        minuteSelect.setAttribute("aria-label", "Minute");
        for (let minute = 0; minute < 60; minute++) {
            minuteSelect.add(new Option(String(minute).padStart(2, "0"), String(minute).padStart(2, "0")));
        }
        minuteSelect.value = String(currentMinute).padStart(2, "0");
        hourLabel.append(hourSelect);
        minuteLabel.append(minuteSelect);
        controls.append(hourLabel, minuteLabel);

        const footer = document.createElement("footer");
        footer.className = "picker-footer";
        footer.append(
            makeButton("Cancel", "picker-text-button", closePicker),
            makeButton("Set time", "picker-primary-button", () =>
                setInputValue(input, `${hourSelect.value}:${minuteSelect.value}`)),
        );
        popover.append(title, controls, footer);
    }

    document.addEventListener("click", (event) => {
        if (activePopover && !activePopover.contains(event.target) && event.target !== activeInput) {
            closePicker();
        }
    });
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && activePopover) {
            event.preventDefault();
            closePicker();
        }
    });

    document.querySelectorAll('input[type="date"], input[type="time"]').forEach((input) => {
        input.addEventListener("click", (event) => {
            event.preventDefault();
            openPicker(input);
        });
        const dialog = input.closest("dialog");
        dialog?.addEventListener("close", closePicker);
    });

    window.addEventListener("resize", () => {
        if (activeInput && activePopover) positionPopover(activeInput, activePopover);
    });
    window.addEventListener("scroll", () => {
        if (activeInput && activePopover) positionPopover(activeInput, activePopover);
    }, true);

    window.PayrollInputs = Object.freeze({ today });
})();
