'use strict';

function toggleTheme(event) {
    const active = document.documentElement.classList.toggle('dark');
    document.querySelector('meta[name="color-scheme"]').content = active ? 'dark' : 'light';
    event.currentTarget.textContent = active ? 'Heller Modus' : 'Dunkler Modus';
    try {
        localStorage.setItem('lambda-theme', active ? 'dark' : 'light');
    } catch {
        // The current page still works without browser storage.
    }
}

function initTheme() {
    const button = document.getElementById('theme');
    if (!button) {
        return;
    }

    const dark = document.documentElement.classList.contains('dark');
    button.textContent = dark ? 'Heller Modus' : 'Dunkler Modus';
    button.addEventListener('click', toggleTheme);
    button.hidden = false;
}

initTheme();

function openPageEditor() {
    const target = document.querySelector('details[id^="edit-"]:target');
    if (target) {
        target.open = true;
    }
}

openPageEditor();
window.addEventListener('hashchange', openPageEditor);

import qrcode from 'qrcode-generator';
import './widgets/temperatures.js';
import './widgets/layout.js';
import './widgets/range.js';
import './widgets/heatmap.js';
import './widgets/csv.js';

function drawEnrollment() {
    const canvas = document.querySelector('canvas[data-otp]');
    if (!canvas) {
        return;
    }
    const qr = qrcode(0, 'M');
    qr.addData(canvas.dataset.otp);
    qr.make();
    const count = qr.getModuleCount();
    canvas.width = canvas.height = (count + 8) * 5;
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#000';
    for (let row = 0; row < count; row++) {
        for (let col = 0; col < count; col++) {
            if (qr.isDark(row, col)) {
                context.fillRect((col + 4) * 5, (row + 4) * 5, 5, 5);
            }
        }
    }
    canvas.hidden = false;
}

drawEnrollment();

function updateDateFilter() {
    const form = document.querySelector('.dashboard-filter');
    if (!form?.elements.period) {
        return;
    }
    const active = form.elements.period.value === 'custom';
    for (const name of ['year', 'season']) {
        const field = form.elements.namedItem(name);
        if (field) {
            const changedDevice = field.dataset.series && form.elements.series
                && field.dataset.series !== form.elements.series.value;
            field.disabled = form.elements.period.value !== name || field.options[0].disabled || Boolean(changedDevice);
        }
    }
    const { start, end } = form.elements;
    for (const field of [start, end]) {
        field.disabled = !active;
        field.required = active;
    }
    end.min = active ? start.value : '';
}

document.querySelector('.dashboard-filter')?.addEventListener('change', updateDateFilter);
window.addEventListener('pageshow', updateDateFilter);
updateDateFilter();

function updateStorageFields() {
    for (const select of document.querySelectorAll('.plant-fields select[name$="_present"]')) {
        const litres = select.form.elements.namedItem(select.name.replace('_present', '_litres'));
        litres.disabled = select.value !== 'yes';
    }
}

document.querySelector('.installations')?.addEventListener('change', updateStorageFields);
window.addEventListener('pageshow', updateStorageFields);
updateStorageFields();

function showUptimeDay(event) {
    const day = event.target.closest('.uptime-day');
    if (day) {
        const output = day.closest('.uptime').querySelector('output');
        output.textContent = day.title;
        output.hidden = false;
    }
}

for (const chart of document.querySelectorAll('.uptime-chart')) {
    chart.addEventListener('pointerover', showUptimeDay);
    chart.addEventListener('click', showUptimeDay);
}

function addTariff(event) {
    const button = event.currentTarget;
    const sections = button.parentElement.querySelectorAll('fieldset');
    const section = sections[0].cloneNode(true);
    section.querySelector('legend').textContent = 'Stromtarif ' + (sections.length + 1);
    for (const input of section.querySelectorAll('input')) {
        input.name += '_' + sections.length;
        if (input.type === 'checkbox') {
            input.checked = false;
        } else {
            input.value = '';
        }
    }
    button.before(section);
    section.querySelector('input').focus();
}

for (const button of document.querySelectorAll('[data-add-tariff]')) {
    button.hidden = false;
    button.addEventListener('click', addTariff);
}
