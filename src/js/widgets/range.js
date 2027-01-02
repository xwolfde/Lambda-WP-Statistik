'use strict';

function handleRangeKey(event) {
    const filter = event.currentTarget;
    const buttons = Array.from(filter.querySelectorAll('a'));
    const index = buttons.indexOf(event.target);
    if (event.key === 'Escape' && filter.open) {
        event.preventDefault();
        filter.open = false;
        filter.querySelector('summary').focus();
    } else if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
        event.preventDefault();
        filter.open = true;
        let next = event.key === 'ArrowUp' ? index - 1 : index + 1;
        if (event.key === 'Home') {
            next = 0;
        } else if (event.key === 'End' || (index === -1 && event.key === 'ArrowUp')) {
            next = buttons.length - 1;
        }
        buttons[(next + buttons.length) % buttons.length].focus();
    } else if (event.key === ' ' && index >= 0) {
        event.preventDefault();
        event.target.click();
    }
}

function closeOtherRanges(event) {
    for (const filter of document.querySelectorAll('.widget-range[open]')) {
        if (!filter.contains(event.target)) {
            filter.open = false;
        }
    }
}

for (const filter of document.querySelectorAll('.widget-range')) {
    filter.addEventListener('keydown', handleRangeKey);
}
document.addEventListener('click', closeOtherRanges);
document.addEventListener('focusin', closeOtherRanges);
