(() => {
    "use strict";

    function escapeCell(value) {
        let text = value === null || value === undefined ? "" : String(value);
        if (/^[\s]*[=+\-@]/.test(text)) text = `'${text}`;
        return `"${text.replaceAll('"', '""')}"`;
    }

    function download(filename, columns, records) {
        const csv = [
            columns.map(([label]) => escapeCell(label)).join(","),
            ...records.map((record) =>
                columns.map(([, key]) => escapeCell(record[key])).join(",")
            ),
        ].join("\r\n");
        const blob = new Blob(["\uFEFF", csv], { type: "text/csv;charset=utf-8" });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = filename;
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 0);
    }

    window.PayrollCsv = Object.freeze({ download });
})();
