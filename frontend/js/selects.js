(() => {
    "use strict";

    const enhancedSelects = new WeakMap();
    let closeOpenMenu = null;
    let generatedId = 0;

    function enhance(select) {
        if (enhancedSelects.has(select)) return;

        const fieldLabel = select.closest("label.field");
        if (fieldLabel) {
            const field = document.createElement("div");
            [...fieldLabel.attributes].forEach(({ name, value }) => field.setAttribute(name, value));
            while (fieldLabel.firstChild) field.append(fieldLabel.firstChild);
            fieldLabel.replaceWith(field);
        }

        const accessibleLabel = select.getAttribute("aria-label");
        const label = accessibleLabel
            ? null
            : select.closest(".field")?.querySelector(":scope > span")
                || select.labels?.[0];
        if (label && !label.id) label.id = `selectLabel${++generatedId}`;

        const wrapper = document.createElement("div");
        wrapper.className = "select-menu";
        select.before(wrapper);
        wrapper.append(select);
        select.classList.add("select-menu-native");
        select.tabIndex = -1;
        select.setAttribute("aria-hidden", "true");

        const trigger = document.createElement("button");
        trigger.className = "select-menu-trigger";
        trigger.type = "button";
        trigger.setAttribute("role", "combobox");
        trigger.setAttribute("aria-haspopup", "listbox");
        trigger.setAttribute("aria-expanded", "false");
        if (accessibleLabel) {
            trigger.setAttribute("aria-label", accessibleLabel);
        } else if (label) {
            trigger.setAttribute("aria-labelledby", label.id);
        } else {
            trigger.setAttribute("aria-label", select.getAttribute("aria-label") || select.name || "Choose an option");
        }
        if (select.required) trigger.setAttribute("aria-required", "true");

        const value = document.createElement("span");
        const arrow = document.createElement("span");
        arrow.className = "select-menu-arrow";
        arrow.setAttribute("aria-hidden", "true");
        trigger.append(value, arrow);

        label?.addEventListener("click", () => trigger.focus());

        const listbox = document.createElement("div");
        listbox.className = "select-menu-options";
        listbox.id = `selectOptions${++generatedId}`;
        listbox.setAttribute("role", "listbox");
        if (accessibleLabel) listbox.setAttribute("aria-label", accessibleLabel);
        else if (label) listbox.setAttribute("aria-labelledby", label.id);
        trigger.setAttribute("aria-controls", listbox.id);

        const error = document.createElement("span");
        error.className = "select-menu-error";
        error.id = `selectError${++generatedId}`;
        error.setAttribute("role", "alert");
        error.hidden = true;
        trigger.setAttribute("aria-describedby", error.id);

        wrapper.append(trigger, listbox);
        wrapper.after(error);

        let optionElements = [];
        let activeIndex = -1;

        function enabledIndexes() {
            return optionElements.flatMap((option, index) => option.disabled ? [] : [index]);
        }

        function sync() {
            const selected = select.selectedOptions[0];
            value.textContent = selected?.label || "Choose an option";
            trigger.disabled = select.matches(":disabled");
            optionElements.forEach((option, index) => {
                option.setAttribute("aria-selected", String(index === select.selectedIndex));
            });
            if (select.validity.valid) {
                trigger.removeAttribute("aria-invalid");
                error.hidden = true;
                error.textContent = "";
            }
            if (trigger.disabled && !listbox.hidden) close();
        }

        function renderOptions() {
            if (!listbox.hidden) close();
            listbox.replaceChildren();
            optionElements = [...select.options].map((source, index) => {
                const option = document.createElement("button");
                option.className = "select-menu-option";
                option.type = "button";
                option.tabIndex = -1;
                option.id = `${listbox.id}Option${index}`;
                option.setAttribute("role", "option");
                option.textContent = source.label;
                option.disabled = source.disabled || source.parentElement?.disabled === true;
                option.setAttribute("aria-disabled", String(option.disabled));
                option.addEventListener("mousedown", (event) => event.preventDefault());
                option.addEventListener("click", () => choose(index));
                listbox.append(option);
                return option;
            });
            if (optionElements.length === 0) {
                const empty = document.createElement("div");
                empty.className = "select-menu-empty";
                empty.textContent = "No options available";
                listbox.append(empty);
            }
            sync();
        }

        function setActive(index) {
            const enabled = enabledIndexes();
            if (enabled.length === 0) {
                trigger.removeAttribute("aria-activedescendant");
                activeIndex = -1;
                return;
            }
            activeIndex = enabled.includes(index)
                ? index
                : enabled.find((candidate) => candidate >= index) ?? enabled[enabled.length - 1];
            trigger.setAttribute("aria-activedescendant", optionElements[activeIndex].id);
            optionElements.forEach((option, current) => {
                option.classList.toggle("is-active", current === activeIndex);
            });
            optionElements[activeIndex].scrollIntoView({ block: "nearest" });
        }

        function close() {
            listbox.hidden = true;
            trigger.setAttribute("aria-expanded", "false");
            trigger.removeAttribute("aria-activedescendant");
            optionElements.forEach((option) => option.classList.remove("is-active"));
            if (closeOpenMenu === close) closeOpenMenu = null;
        }

        function open() {
            if (closeOpenMenu && closeOpenMenu !== close) closeOpenMenu();
            sync();
            listbox.hidden = false;
            trigger.setAttribute("aria-expanded", "true");
            closeOpenMenu = close;
            const selectedIndex = select.selectedIndex;
            setActive(optionElements[selectedIndex]?.disabled ? enabledIndexes()[0] : selectedIndex);
        }

        function moveActive(direction) {
            const enabled = enabledIndexes();
            if (enabled.length === 0) return;
            const current = enabled.indexOf(activeIndex);
            const next = current === -1
                ? 0
                : (current + direction + enabled.length) % enabled.length;
            setActive(enabled[next]);
        }

        function choose(index) {
            if (!optionElements[index] || optionElements[index].disabled) return;
            select.selectedIndex = index;
            select.dispatchEvent(new Event("change", { bubbles: true }));
            close();
            trigger.focus();
        }

        trigger.addEventListener("focus", sync);
        trigger.addEventListener("click", () => {
            sync();
            if (listbox.hidden) open();
            else close();
        });
        trigger.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !listbox.hidden) {
                event.preventDefault();
                close();
            } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                if (listbox.hidden) open();
                else moveActive(event.key === "ArrowDown" ? 1 : -1);
            } else if (event.key === "Home" || event.key === "End") {
                event.preventDefault();
                if (listbox.hidden) open();
                const enabled = enabledIndexes();
                setActive(event.key === "Home" ? enabled[0] : enabled[enabled.length - 1]);
            } else if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                if (listbox.hidden) open();
                else if (activeIndex >= 0) choose(activeIndex);
            }
        });
        trigger.addEventListener("blur", close);
        select.addEventListener("change", sync);
        select.addEventListener("invalid", (event) => {
            event.preventDefault();
            error.textContent = select.validationMessage || "Choose an option.";
            error.hidden = false;
            trigger.setAttribute("aria-invalid", "true");
            trigger.focus();
        });
        select.form?.addEventListener("reset", () => window.setTimeout(sync, 0));

        const optionObserver = new MutationObserver(renderOptions);
        optionObserver.observe(select, {
            attributes: true,
            attributeFilter: ["disabled", "label", "selected", "value"],
            childList: true,
            characterData: true,
            subtree: true,
        });

        enhancedSelects.set(select, { sync });
        renderOptions();
    }

    document.addEventListener("pointerdown", (event) => {
        if (
            closeOpenMenu
            && (!(event.target instanceof Element) || !event.target.closest(".select-menu"))
        ) {
            closeOpenMenu();
        }
    });

    const documentObserver = new MutationObserver((records) => {
        records.forEach((record) => {
            record.addedNodes.forEach((node) => {
                if (!(node instanceof Element)) return;
                if (node.matches("select")) enhance(node);
                node.querySelectorAll("select").forEach(enhance);
            });
        });
    });
    documentObserver.observe(document.documentElement, { childList: true, subtree: true });
    document.querySelectorAll("select").forEach(enhance);

    window.PayrollSelects = Object.freeze({
        refresh: (root = document) => root.querySelectorAll("select").forEach((select) => {
            enhancedSelects.get(select)?.sync();
        }),
    });
})();
