import { Controller } from '@hotwired/stimulus';

const SVG = 'http://www.w3.org/2000/svg';
const number = new Intl.NumberFormat('fr-FR');

/** Courbe des visiteurs, avec la période précédente en repère, sur un seul axe. */
export default class extends Controller {
    static values = { series: Array, height: { type: Number, default: 300 } };
    static targets = ['canvas', 'tooltip'];

    connect() {
        this.observer = new ResizeObserver(() => this.render());
        this.observer.observe(this.canvasTarget);
    }

    disconnect() {
        this.observer?.disconnect();
    }

    render() {
        const width = this.canvasTarget.clientWidth;
        const data = this.seriesValue;
        if (!width || !data.length) return;
        const height = this.heightValue;
        const pad = { top: 18, right: 14, bottom: 30, left: 36 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;
        const max = this.niceMax(Math.max(4, ...data.map(d => Math.max(d.visitors, d.previous))));
        const x = index => pad.left + (data.length > 1 ? plotW * index / (data.length - 1) : plotW / 2);
        const y = value => pad.top + plotH - value / max * plotH;

        const total = data.reduce((sum, d) => sum + d.visitors, 0);
        const svg = this.el('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'img', tabindex: 0, 'aria-label': `Visiteurs : ${number.format(total)} sur la période. Flèches gauche et droite pour parcourir les dates.` });
        for (let i = 0; i <= 4; i++) {
            const value = max / 4 * i;
            svg.append(this.el('line', { x1: pad.left, x2: width - pad.right, y1: y(value), y2: y(value), class: i ? 'chart-grid' : 'chart-baseline' }));
            svg.append(this.el('text', { x: pad.left - 10, y: y(value) + 4, class: 'chart-axis', 'text-anchor': 'end' }, number.format(value)));
        }
        const every = Math.max(1, Math.ceil(data.length / Math.max(2, Math.floor(plotW / 64))));
        data.forEach((d, i) => { if (i % every === 0) svg.append(this.el('text', { x: x(i), y: height - 8, class: 'chart-axis', 'text-anchor': i === 0 ? 'start' : 'middle' }, d.short)); });

        const line = key => data.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(d[key]).toFixed(1)}`).join('');
        if (data.some(d => d.previous)) svg.append(this.el('path', { d: line('previous'), class: 'chart-before' }));
        svg.append(this.el('path', { d: `${line('visitors')}L${x(data.length - 1)},${y(0)}L${x(0)},${y(0)}Z`, class: 'chart-area' }));
        svg.append(this.el('path', { d: line('visitors'), class: 'chart-now', pathLength: 1 }));

        const guide = this.el('line', { y1: pad.top, y2: y(0), class: 'chart-guide', visibility: 'hidden' });
        const dot = this.el('circle', { r: 5, class: 'chart-dot', visibility: 'hidden' });
        svg.append(guide, dot);
        const show = index => {
            this.index = Math.max(0, Math.min(data.length - 1, index));
            const d = data[this.index];
            for (const attribute of ['x1', 'x2']) guide.setAttribute(attribute, x(this.index));
            dot.setAttribute('cx', x(this.index));
            dot.setAttribute('cy', y(d.visitors));
            [guide, dot].forEach(node => node.setAttribute('visibility', 'visible'));
            this.tooltip(d, x(this.index));
        };
        const hide = () => {
            [guide, dot].forEach(node => node.setAttribute('visibility', 'hidden'));
            this.tooltipTarget.hidden = true;
        };
        svg.addEventListener('pointermove', event => show(Math.round((event.clientX - svg.getBoundingClientRect().left - pad.left) / plotW * (data.length - 1))));
        svg.addEventListener('pointerleave', hide);
        svg.addEventListener('focus', () => svg.matches(':focus-visible') && show(data.length - 1));
        svg.addEventListener('blur', hide);
        svg.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            show((this.index ?? data.length) + (event.key === 'ArrowLeft' ? -1 : 1));
        });
        this.canvasTarget.replaceChildren(svg);
    }

    tooltip(d, left) {
        const row = (key, label, value) => `<span>${key ? `<i class="chart-key ${key}"></i>` : ''}${label}<b>${number.format(value)}</b></span>`;
        this.tooltipTarget.innerHTML = `<strong>${d.label}</strong>${row('chart-key-now', 'Visiteurs', d.visitors)}${row('chart-key-before', 'Période d’avant', d.previous)}${row('', 'Pages vues', d.views)}`;
        this.tooltipTarget.hidden = false;
        const limit = this.canvasTarget.clientWidth - this.tooltipTarget.offsetWidth;
        this.tooltipTarget.style.left = `${Math.max(0, left > limit ? left - this.tooltipTarget.offsetWidth - 14 : left + 14)}px`;
    }

    /** Graduations entières : un quart de visiteur n'existe pas. */
    niceMax(value) {
        for (let power = 1; ; power *= 10) {
            const step = [1, 2, 3, 5].find(multiple => 4 * multiple * power >= value);
            if (step) return 4 * step * power;
        }
    }

    el(name, attributes, text) {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        if (text !== undefined) node.textContent = text;
        return node;
    }
}
