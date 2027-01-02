'use strict';

function openWidgetInfo(event) {
    document.getElementById(event.currentTarget.getAttribute('aria-controls')).showModal();
}

for (const button of document.querySelectorAll('.widget-info')) {
    button.hidden = false;
    button.addEventListener('click', openWidgetInfo);
}

function initViewEditor(editor) {
    function refresh() {
        for (const row of editor.children) {
            row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling;
            row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling;
        }
    }

    function move(event) {
        const button = event.currentTarget;
        const row = button.closest('[data-widget]');
        if (button.dataset.move === 'up') {
            row.previousElementSibling.before(row);
        } else {
            row.nextElementSibling.after(row);
        }
        refresh();
        const focus = button.disabled ? row.querySelector('[data-move]:enabled') : button;
        focus.focus();
    }

    refresh();
    for (const button of editor.querySelectorAll('[data-move]')) {
        button.hidden = false;
        button.addEventListener('click', move);
    }
}

for (const editor of document.querySelectorAll('.view-options')) {
    initViewEditor(editor);
}
