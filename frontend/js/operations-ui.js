(() => {
    "use strict";

    function renderRows(body, rows, emptyMessage, columnCount) {
        body.replaceChildren();
        if (rows.length === 0) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");
            cell.className = "empty-state";
            cell.colSpan = columnCount;
            cell.textContent = emptyMessage;
            row.append(cell);
            body.append(row);
            return;
        }

        for (const values of rows) {
            const row = document.createElement("tr");
            for (const value of values) {
                const cell = document.createElement("td");
                if (value instanceof Node) {
                    cell.append(value);
                } else {
                    cell.textContent = value === null || value === undefined || value === "" ? "—" : String(value);
                }
                row.append(cell);
            }
            body.append(row);
        }
    }

    function renderLoadingRows(body, columnCount, rowCount = 4) {
        body.replaceChildren();
        for (let rowIndex = 0; rowIndex < rowCount; rowIndex += 1) {
            const row = document.createElement("tr");
            for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
                const cell = document.createElement("td");
                const skeleton = document.createElement("span");
                skeleton.className = "skeleton skeleton-cell";
                skeleton.setAttribute("aria-hidden", "true");
                skeleton.style.setProperty(
                    "--skeleton-width",
                    `${[68, 82, 56, 73][(rowIndex + columnIndex) % 4]}%`
                );
                cell.append(skeleton);
                row.append(cell);
            }
            body.append(row);
        }
    }

    function error(elementId, error) {
        const element = document.getElementById(elementId);
        if (!element) return;
        element.textContent = PayrollSession.handleAuthError(error);
        element.hidden = false;
    }

    function clearError(elementId) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = "";
            element.hidden = true;
        }
    }

    function currency(value) {
        return new Intl.NumberFormat(undefined, {
            style: "currency",
            currency: "PHP",
            minimumFractionDigits: 2,
        }).format(Number(value) || 0);
    }

    function number(value, digits = 2) {
        const parsed = Number(value);
        return Number.isFinite(parsed) ? parsed.toFixed(digits) : "0.00";
    }

    function employeeName(record) {
        return [record.first_name, record.middle_name, record.last_name].filter(Boolean).join(" ");
    }

    function option(value, label) {
        const item = document.createElement("option");
        item.value = String(value);
        item.textContent = label;
        return item;
    }

    function actionButton(label, className, onClick) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = className;
        button.textContent = label;
        button.addEventListener("click", (event) => onClick(event.currentTarget));
        return button;
    }

    function formatAuditDetails(details) {
        if (details === null || details === undefined || details === "") return "—";
        let values = details;
        if (typeof details === "string") {
            try {
                values = JSON.parse(details);
            } catch {
                return "Additional details recorded.";
            }
        }
        if (!values || typeof values !== "object" || Array.isArray(values)) {
            return "Additional details recorded.";
        }
        const entries = Object.entries(values);
        if (entries.length === 0) return "—";
        return entries.map(([key, value]) => {
            const label = key.replaceAll("_", " ").replace(/^./, (character) => character.toUpperCase());
            const displayValue = value === null || value === undefined || value === ""
                ? "—"
                : typeof value === "boolean"
                    ? (value ? "Yes" : "No")
                    : typeof value === "object"
                        ? "Updated"
                        : String(value);
            return `${label}: ${displayValue}`;
        }).join("; ");
    }

    window.PayrollOperationsUI = Object.freeze({
        renderRows,
        renderLoadingRows,
        error,
        clearError,
        currency,
        number,
        employeeName,
        option,
        actionButton,
        formatAuditDetails,
    });
})();
