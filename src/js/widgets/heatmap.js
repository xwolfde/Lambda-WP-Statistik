'use strict';

function initHeatmap(table) {
    const widget = table.closest('.heatmap');
    const output = widget.querySelector('output');
    const toggle = widget.querySelector('.heatmap-legend button');
    const rows = table.tBodies[0].rows;
    let active = rows[0].cells[1];

    function show(cell) {
        if (!cell) {
            return;
        }
        active.tabIndex = -1;
        active.classList.remove('inspected');
        active = cell;
        active.tabIndex = 0;
        active.classList.add('inspected');
        const hour = table.tHead.rows[0].cells[cell.cellIndex].textContent;
        output.textContent = cell.parentElement.cells[0].textContent + ' · ' + hour + ' Uhr · ' + cell.getAttribute('aria-label');
    }

    function inspect(event) {
        const cell = event.target.closest('td');
        if (cell && (event.type !== 'pointerover' || !table.contains(document.activeElement))) {
            show(cell);
        }
    }

    function navigate(event) {
        if (event.key === 'Escape') {
            output.textContent = '';
            active.classList.remove('inspected');
            return;
        }
        const moves = { ArrowLeft: [0,-1], ArrowRight: [0,1], ArrowUp: [-1,0], ArrowDown: [1,0] };
        if (!Object.hasOwn(moves, event.key)) {
            return;
        }
        event.preventDefault();
        const [dy, dx] = moves[event.key];
        const row = rows[active.parentElement.sectionRowIndex + dy];
        const col = active.cellIndex + dx;
        if (row && col > 0 && col < row.cells.length) {
            row.cells[col].focus();
        }
    }

    function switchDisplay() {
        const colors = table.classList.toggle('colors');
        toggle.textContent = colors ? 'Wertetabelle' : 'Heatmap';
    }

    for (const cell of table.querySelectorAll('td')) {
        cell.tabIndex = -1;
    }
    active.tabIndex = 0;
    table.classList.add('colors');
    widget.querySelector('#heatmap-hint span').hidden = false;
    toggle.hidden = false;
    toggle.addEventListener('click', switchDisplay);
    table.addEventListener('focusin', inspect);
    table.addEventListener('pointerover', inspect);
    table.addEventListener('click', inspect);
    table.addEventListener('keydown', navigate);
}

const heatmap = document.getElementById('heatmap-grid');
if (heatmap) {
    initHeatmap(heatmap);
}
