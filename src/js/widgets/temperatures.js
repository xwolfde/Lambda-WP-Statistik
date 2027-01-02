'use strict';

function svgNode(parent, tag, attributes, text = '') {
    const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [key, value] of Object.entries(attributes)) {
        node.setAttribute(key, value);
    }
    node.textContent = text;
    parent.append(node);
    return node;
}

function initTemperatures() {
    const plot = document.getElementById('temperature-plot');
    if (!plot) {
        return;
    }
    const widget = plot.closest('section');
    const list = widget.querySelector('#temperature-list');
    const controls = widget.querySelector('.view-switch');
    const svg = plot.querySelector('svg');
    const tip = plot.querySelector('.temperature-tip');
    const sensors = Array.from(widget.querySelectorAll('li'));
    const rows = Array.from(list.querySelectorAll('tbody tr'));
    const values = [];
    const points = [];
    for (const row of rows) {
        const readings = [];
        for (const cell of row.querySelectorAll('td')) {
            const value = cell.dataset.value === '' ? null : Number(cell.dataset.value);
            readings.push({ value, partial: cell.textContent.includes('*'), text: cell.textContent.trim() });
            if (value !== null) {
                values.push(value);
            }
        }
        points.push({ label: row.cells[0].textContent, readings });
    }
    if (!values.length) {
        return;
    }
    const min = Math.min(...values);
    const max = Math.max(...values);
    const tick = [1, 2, 5, 10, 20, 50, 100].find(function fits(size) {
        return (max - min) / size <= 6;
    });
    const low = Math.floor(min / tick) * tick - (min === max ? tick : 0);
    const high = Math.ceil(max / tick) * tick + (min === max ? tick : 0);
    const left = 44;
    const top = 16;
    let right, bottom, guide, selected;

    function x(i) {
        return left + (right - left) * (points.length === 1 ? 0.5 : i / (points.length - 1));
    }

    function y(value) {
        return bottom - (bottom - top) * (value - low) / (high - low);
    }

    function hide() {
        selected = null;
        guide?.replaceChildren();
        tip.hidden = true;
    }

    function show(i) {
        selected = Math.max(0, Math.min(points.length - 1, i));
        const point = points[selected];
        const at = x(selected);
        guide.replaceChildren();
        svgNode(guide, 'line', { x1: at, x2: at, y1: top, y2: bottom, class: 'guide' });
        tip.replaceChildren(point.label);
        for (const [index, reading] of point.readings.entries()) {
            const sensor = sensors[index];
            const line = document.createElement('div');
            const strong = document.createElement('strong');
            strong.className = sensor.className;
            strong.textContent = reading.text + (reading.value === null ? '' : ' °C');
            line.append(strong, ' ' + sensor.textContent);
            tip.append(line);
            if (reading.value !== null) {
                svgNode(guide, 'circle', { cx: at, cy: y(reading.value), r: 4, class: sensor.className });
            }
        }
        tip.hidden = false;
        tip.style.left = Math.max(0, at + tip.offsetWidth + 12 < svg.clientWidth ? at + 12 : at - tip.offsetWidth - 12) + 'px';
    }

    function draw() {
        if (!svg.clientWidth) {
            return;
        }
        const wide = svg.clientWidth > 640 && sensors.length <= 8 && sensors.every(function fitsLabel(sensor) {
            return sensor.textContent.length <= 16;
        });
        right = svg.clientWidth - (wide ? 142 : 12);
        bottom = svg.clientHeight - 34;
        svg.replaceChildren();
        for (let t = low; t <= high; t += tick) {
            svgNode(svg, 'line', { x1: left, x2: right, y1: y(t), y2: y(t) });
            svgNode(svg, 'text', { x: left - 8, y: y(t) + 4, 'text-anchor': 'end' }, t.toLocaleString('de-DE') + '°');
        }
        const labels = Math.min(points.length, Math.max(2, Math.floor((right - left) / 115)));
        for (let k = 0; k < labels; k++) {
            const i = Math.round(k * (points.length - 1) / Math.max(1, labels - 1));
            const anchor = k === 0 ? 'start' : (k === labels - 1 ? 'end' : 'middle');
            const label = points[i].label;
            const tick = plot.hasAttribute('data-date-only') ? label.slice(0, 10) : label.slice(0, 6) + ' ' + label.slice(11, 16);
            svgNode(svg, 'text', { x: x(i), y: bottom + 22, 'text-anchor': anchor }, tick);
        }
        const ends = [];
        for (const [s, sensor] of sensors.entries()) {
            let path = '';
            let connected = false;
            for (const [i, point] of points.entries()) {
                const reading = point.readings[s];
                const next = points[i + 1]?.readings[s];
                if (reading.value === null) {
                    connected = false;
                    continue;
                }
                const cy = y(reading.value);
                const isolated = reading.partial || (!connected && (next?.value == null || next.partial));
                if (isolated) {
                    svgNode(svg, 'circle', { cx: x(i), cy, r: 3, class: sensor.className });
                } else {
                    path += (connected ? 'L' : 'M') + x(i).toFixed(2) + ' ' + cy.toFixed(2);
                }
                connected = !reading.partial;
                if (i === points.length - 1) {
                    ends.push({ sensor, cy });
                }
            }
            svgNode(svg, 'path', { d: path, class: sensor.className });
        }
        if (wide) {
            ends.sort(function byHeight(a, b) {
                return a.cy - b.cy;
            });
            let baseline = top - 18;
            for (const [i, end] of ends.entries()) {
                baseline = Math.min(bottom - (ends.length - i - 1) * 18, Math.max(baseline + 18, end.cy));
                svgNode(svg, 'text', { x: right + 12, y: baseline + 4, class: end.sensor.className }, end.sensor.textContent);
            }
        }
        guide = svgNode(svg, 'g', {});
        if (selected !== null) {
            show(selected);
        }
    }

    function inspect(event) {
        const offset = event.clientX - svg.getBoundingClientRect().left - left;
        show(Math.round(offset / (right - left) * (points.length - 1)));
    }

    function navigate(event) {
        if (event.key === 'Escape') {
            hide();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            show(selected === null ? 0 : selected + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    }

    function switchView(event) {
        hide();
        for (const button of controls.querySelectorAll('button')) {
            const active = event.currentTarget === button;
            button.setAttribute('aria-pressed', String(active));
            document.getElementById(button.getAttribute('aria-controls')).hidden = !active;
        }
        draw();
    }

    for (const button of controls.querySelectorAll('button')) {
        button.addEventListener('click', switchView);
    }
    svg.addEventListener('pointermove', inspect);
    svg.addEventListener('pointerdown', inspect);
    svg.addEventListener('pointerleave', function leaveChart(event) {
        if (event.pointerType !== 'touch') {
            hide();
        }
    });
    document.addEventListener('pointerdown', function dismissOutside(event) {
        if (!plot.contains(event.target)) {
            hide();
        }
    });
    svg.addEventListener('blur', hide);
    svg.addEventListener('keydown', navigate);
    list.hidden = true;
    controls.hidden = plot.hidden = false;
    hide();
    draw();
    new ResizeObserver(draw).observe(svg);
}

initTemperatures();
