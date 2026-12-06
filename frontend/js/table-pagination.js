(() => {
    "use strict";

    const PAGE_SIZE = 10;
    const tableStates = new WeakMap();
    const collectionStates = new WeakMap();
    const activeStates = new Set();

    function createControls(state) {
        const controls = document.createElement("div");
        controls.className = "pagination-controls";
        controls.hidden = true;

        const summary = document.createElement("p");
        summary.className = "pagination-summary";
        summary.setAttribute("role", "status");
        summary.setAttribute("aria-live", "polite");

        const navigation = document.createElement("nav");
        navigation.className = "pagination-navigation";
        navigation.setAttribute("aria-label", "Pagination");

        controls.append(summary, navigation);
        state.controls = controls;
        state.summary = summary;
        state.navigation = navigation;
    }

    function tableRows(body) {
        return Array.from(body.rows);
    }

    function isPlaceholder(rows) {
        return rows.length === 0
            || rows.some((row) => row.querySelector(".empty-state"))
            || rows.every((row) => row.querySelector(".skeleton"));
    }

    function makeButton(state, label, page, { current = false, disabled = false } = {}) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = `${current ? "btn-primary" : "btn-secondary"} btn-small pagination-button`;
        button.textContent = label;
        button.disabled = disabled;
        button.setAttribute("aria-label", current ? `Page ${page}, current page` : `Go to page ${page}`);
        if (current) button.setAttribute("aria-current", "page");
        button.addEventListener("click", () => {
            state.page = page;
            render(state);
        });
        return button;
    }

    function appendPageButtons(state, pageCount) {
        const first = Math.max(1, state.page - 2);
        const last = Math.min(pageCount, first + 4);
        const start = Math.max(1, last - 4);

        state.navigation.replaceChildren();
        state.navigation.append(
            makeButton(state, "Previous", Math.max(1, state.page - 1), {
                disabled: state.page === 1,
            })
        );

        if (start > 1) {
            state.navigation.append(makeButton(state, "1", 1, { current: state.page === 1 }));
            if (start > 2) {
                const ellipsis = document.createElement("span");
                ellipsis.className = "pagination-ellipsis";
                ellipsis.setAttribute("aria-hidden", "true");
                ellipsis.textContent = "…";
                state.navigation.append(ellipsis);
            }
        }

        for (let page = start; page <= last; page += 1) {
            if (page === 1 && start === 1) {
                state.navigation.append(makeButton(state, "1", page, { current: state.page === page }));
                continue;
            }
            state.navigation.append(makeButton(state, String(page), page, { current: state.page === page }));
        }

        if (last < pageCount) {
            if (last < pageCount - 1) {
                const ellipsis = document.createElement("span");
                ellipsis.className = "pagination-ellipsis";
                ellipsis.setAttribute("aria-hidden", "true");
                ellipsis.textContent = "…";
                state.navigation.append(ellipsis);
            }
            state.navigation.append(makeButton(state, String(pageCount), pageCount, {
                current: state.page === pageCount,
            }));
        }

        state.navigation.append(
            makeButton(state, "Next", Math.min(pageCount, state.page + 1), {
                disabled: state.page === pageCount,
            })
        );
    }

    function render(state, items = state.getItems()) {
        if (state.kind === "table" && isPlaceholder(items)) {
            items.forEach((item) => { item.hidden = false; });
            state.page = 1;
            state.controls.hidden = true;
            return;
        }

        const count = items.length;
        const pageCount = Math.ceil(count / PAGE_SIZE);
        if (pageCount <= 1) {
            state.page = 1;
            items.forEach((item) => { item.hidden = false; });
            state.controls.hidden = true;
            return;
        }

        state.page = Math.min(Math.max(1, state.page), pageCount);
        const firstIndex = (state.page - 1) * PAGE_SIZE;
        const lastIndex = Math.min(firstIndex + PAGE_SIZE, count);
        items.forEach((item, index) => {
            item.hidden = index < firstIndex || index >= lastIndex;
        });

        state.summary.textContent = `Showing ${firstIndex + 1}–${lastIndex} of ${count}`;
        state.controls.hidden = false;
        appendPageButtons(state, pageCount);
    }

    function attachTable(body) {
        if (tableStates.has(body)) return;

        const table = body.closest("table");
        if (!table) return;
        const anchor = table.closest(".table-wrap") || table;
        const state = {
            kind: "table",
            page: 1,
            controls: null,
            getItems: () => tableRows(body),
            anchor,
        };
        createControls(state);
        anchor.parentNode?.insertBefore(state.controls, anchor.nextSibling);

        const observer = new MutationObserver(() => {
            state.page = 1;
            render(state);
        });
        observer.observe(body, { childList: true });
        state.observer = observer;
        tableStates.set(body, state);
        activeStates.add(state);
        render(state);
    }

    function detachTable(body) {
        const state = tableStates.get(body);
        if (!state) return;
        state.observer.disconnect();
        state.controls.remove();
        tableStates.delete(body);
        activeStates.delete(state);
    }

    function visitBodies(node, callback) {
        if (!(node instanceof Element)) return;
        if (node.matches("tbody")) callback(node);
        node.querySelectorAll("tbody").forEach(callback);
    }

    const documentObserver = new MutationObserver((changes) => {
        changes.forEach((change) => {
            change.addedNodes.forEach((node) => visitBodies(node, attachTable));
            change.removedNodes.forEach((node) => visitBodies(node, detachTable));
        });
    });
    documentObserver.observe(document.documentElement, { childList: true, subtree: true });
    document.querySelectorAll("tbody").forEach(attachTable);

    function refreshItems(container, selector, { reset = false } = {}) {
        let state = collectionStates.get(container);
        if (!state || state.selector !== selector) {
            state = {
                kind: "collection",
                page: 1,
                selector,
                controls: null,
                getItems: () => Array.from(container.querySelectorAll(selector)),
            };
            createControls(state);
            collectionStates.set(container, state);
            activeStates.add(state);
        }

        if (!container.contains(state.controls)) container.append(state.controls);
        if (reset) state.page = 1;
        render(state);
    }

    window.addEventListener("beforeprint", () => {
        activeStates.forEach((state) => {
            state.getItems().forEach((item) => { item.hidden = false; });
            state.controls.hidden = true;
        });
    });

    window.addEventListener("afterprint", () => {
        activeStates.forEach((state) => render(state));
    });

    window.PayrollPagination = Object.freeze({
        pageSize: PAGE_SIZE,
        refreshItems,
    });
})();
