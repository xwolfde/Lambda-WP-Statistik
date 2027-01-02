function label(element) {
    return element?.textContent.trim().replace(/\s+/g, ' ') ?? '';
}

function measurement(text) {
    if (/^(?:–|Keine Daten)(?: \*)?$/.test(text)) {
        return '';
    }
    const match = /^(-?\d+(?:\.\d{3})*(?:,\d+)?)(?: (?:kWh|€|%|h|kW|°C))?$/.exec(text);
    return match ? match[1].replaceAll('.', '') : text;
}

function csvCell(value) {
    if (/^[=+@-]/.test(value) && !/^-\d+(?:,\d+)?(?: \*)?$/.test(value)) {
        value = "'" + value;
    }
    return /[;"\r\n]/.test(value) ? '"' + value.replaceAll('"', '""') + '"' : value;
}

function tableRows(widget, tables) {
    const first = tables[0];
    const columns = [];
    const comparison = widget.dataset.widget === 'comparison';
    const timeline = widget.classList.contains('timeline');
    const heatmap = first.id === 'heatmap-grid';
    if (comparison) columns.push('Betriebsart');
    if (timeline) columns.push('Messkanal', 'Einheit');
    if (heatmap) columns.push('Messgröße');

    const fields = first.querySelectorAll('[data-column]');
    if (fields.length) {
        columns.push('Monat');
        for (const field of fields) {
            columns.push(field.dataset.column);
        }
    } else {
        for (const cell of first.tHead.rows[0].cells) {
            const unit = cell.dataset.unit || (widget.dataset.widget === 'temperatures' && cell.cellIndex ? '°C' : '');
            columns.push(label(cell) + (unit ? ' (' + unit + ')' : ''));
        }
    }

    const rows = [columns];
    for (const table of tables) {
        const prefix = [];
        if (comparison) prefix.push(label(table.caption));
        if (timeline) prefix.push(table.closest('[role="region"]').getAttribute('aria-label'), table.dataset.unit);
        if (heatmap) prefix.push(table.getAttribute('aria-label'));
        for (const row of table.querySelectorAll('tbody tr, tfoot tr')) {
            const values = [...prefix];
            for (const cell of row.cells) {
                if (!cell.hasAttribute('data-skip-export')) {
                    values.push(cell.tagName === 'TH' ? label(cell) : measurement(label(cell)));
                }
            }
            rows.push(values);
        }
    }
    return rows;
}

function uptimeRows(widget) {
    const rows = [['Monat', 'Datum', 'Tagesdetails und Sperrzeiten']];
    for (const list of widget.querySelectorAll('dl')) {
        const month = label(list.previousElementSibling);
        for (const day of list.querySelectorAll('dt')) {
            rows.push([month, label(day), label(day.nextElementSibling)]);
        }
    }
    return rows;
}

function exportReport(event) {
    const button = event.currentTarget;
    const widget = button.closest('[data-widget]');
    const tables = widget.querySelectorAll('table');
    const rows = tables.length ? tableRows(widget, tables) : uptimeRows(widget);
    const lines = [];
    for (const row of rows) {
        lines.push(row.map(csvCell).join(';'));
    }
    const link = document.createElement('a');
    const names = {annual: 'Jahresverbrauch', monthly: 'Monatsbilanz', comparison: 'Zeitvergleich'};
    const key = widget.dataset.widget;
    const date = button.dataset.exportReport;
    link.download = (names[key] || key) + (date ? '-' + date : '') + '.csv';
    link.href = URL.createObjectURL(new Blob(['\uFEFF', lines.join('\r\n')], {type: 'text/csv;charset=utf-8'}));
    link.click();
    setTimeout(URL.revokeObjectURL, 1000, link.href);
}

function addExportButton(widget) {
    const heading = widget.querySelector('h2');
    const tools = document.createElement('div');
    tools.className = 'widget-export-tools';
    const filter = widget.querySelector(':scope > .widget-range, :scope > form[action="./#uptime"]');
    heading.after(tools);
    if (filter) {
        tools.append(filter);
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = 'CSV';
    button.setAttribute('aria-label', label(heading) + ' als CSV');
    tools.append(button);
    return button;
}

for (const widget of document.querySelectorAll('.widget[data-widget]')) {
    const report = widget.querySelector('[data-export-report]');
    const series = widget.matches('.daily-heating, .temperatures, .heatmap, .timeline, [data-widget="intervals"]');
    const daily = widget.matches('.uptime') && widget.querySelector('dl dt');
    if (daily || ((report || series) && widget.querySelector('table tbody tr'))) {
        const button = report || addExportButton(widget);
        button.addEventListener('click', exportReport);
        button.hidden = false;
    }
}
