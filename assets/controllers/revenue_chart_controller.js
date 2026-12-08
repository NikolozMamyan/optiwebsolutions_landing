import { Controller } from '@hotwired/stimulus';

const SVG = 'http://www.w3.org/2000/svg';
const euro = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
const compact = new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 });

/** Barres empilées (encaissé + en attente) et courbe des devis, sur un seul axe en euros HT. */
export default class extends Controller {
    static values = { series: Array, quotes: { type: Boolean, default: true }, height: { type: Number, default: 320 } };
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
        if (!width) return;
        const height = this.heightValue;
        const pad = { top: 16, right: 8, bottom: 30, left: 52 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;
        const data = this.seriesValue;
        const max = this.niceMax(Math.max(1, ...data.map((d) => Math.max(d.paid + d.pending, this.quotesValue ? d.quotes : 0))));
        const y = (value) => pad.top + plotH - (value / max) * plotH;
        const step = plotW / data.length;
        const barW = Math.max(6, Math.min(44, step * 0.56));

        const svg = this.el('svg', { width, height, viewBox: `0 0 ${width} ${height}`, role: 'img', 'aria-label': 'Graphique du chiffre d’affaires' });
        for (let i = 0; i <= 4; i++) {
            const value = (max / 4) * i;
            svg.append(this.el('line', { x1: pad.left, x2: width - pad.right, y1: y(value), y2: y(value), class: i ? 'chart-grid' : 'chart-baseline' }));
            svg.append(this.el('text', { x: pad.left - 10, y: y(value) + 4, class: 'chart-axis', 'text-anchor': 'end' }, `${compact.format(value)} €`));
        }

        const labelEvery = step < 34 ? Math.ceil(34 / step) : 1;
        data.forEach((d, i) => {
            const cx = pad.left + step * i + step / 2;
            const group = this.el('g', { class: 'chart-column', tabindex: 0 });
            group.append(this.el('rect', { x: cx - step / 2, y: pad.top, width: step, height: plotH, class: 'chart-hit' }));
            const paidTop = y(d.paid);
            if (d.paid > 0) group.append(this.el('path', { d: this.bar(cx - barW / 2, paidTop, barW, y(0) - paidTop, d.pending > 0 ? 0 : 4), class: 'chart-paid' }));
            if (d.pending > 0) {
                const top = y(d.paid + d.pending);
                const bottom = d.paid > 0 ? paidTop - 2 : y(0);
                group.append(this.el('path', { d: this.bar(cx - barW / 2, top, barW, Math.max(1, bottom - top), 4), class: 'chart-pending' }));
            }
            if (i % labelEvery === 0) svg.append(this.el('text', { x: cx, y: height - 8, class: 'chart-axis', 'text-anchor': 'middle' }, d.label));
            group.addEventListener('mouseenter', () => this.show(d, cx, group));
            group.addEventListener('focus', () => this.show(d, cx, group));
            group.addEventListener('mouseleave', () => this.hide(group));
            group.addEventListener('blur', () => this.hide(group));
            svg.append(group);
        });

        if (this.quotesValue && data.some((d) => d.quotes > 0)) {
            const points = data.map((d, i) => [pad.left + step * i + step / 2, y(d.quotes)]);
            svg.append(this.el('polyline', { points: points.map((p) => p.join(',')).join(' '), class: 'chart-quotes' }));
            points.forEach(([px, py], i) => data[i].quotes > 0 && svg.append(this.el('circle', { cx: px, cy: py, r: 4, class: 'chart-quotes-dot' })));
        }

        this.canvasTarget.replaceChildren(svg);
    }

    show(d, cx, group) {
        group.classList.add('is-active');
        const rows = [['chart-key-paid', 'Encaissé', d.paid], ['chart-key-pending', 'En attente', d.pending]];
        if (this.quotesValue) rows.push(['chart-key-quotes', 'Devis émis', d.quotes]);
        this.tooltipTarget.innerHTML = `<strong>${d.label}</strong><span class="chart-tip-total">${euro.format(d.paid + d.pending)} facturé</span>`
            + rows.map(([key, label, value]) => `<span><i class="chart-key ${key}"></i>${label}<b>${euro.format(value)}</b></span>`).join('');
        this.tooltipTarget.hidden = false;
        const max = this.canvasTarget.clientWidth - this.tooltipTarget.offsetWidth;
        this.tooltipTarget.style.left = `${Math.max(0, Math.min(max, cx - this.tooltipTarget.offsetWidth / 2))}px`;
    }

    hide(group) {
        group.classList.remove('is-active');
        this.tooltipTarget.hidden = true;
    }

    bar(x, y, w, h, r) {
        r = Math.min(r, w / 2, h);
        return `M${x},${y + h} V${y + r} Q${x},${y} ${x + r},${y} H${x + w - r} Q${x + w},${y} ${x + w},${y + r} V${y + h} Z`;
    }

    niceMax(value) {
        const power = 10 ** Math.floor(Math.log10(value));
        return [1, 2, 2.5, 5, 10].map((m) => m * power).find((m) => m >= value);
    }

    el(name, attributes, text) {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        if (text !== undefined) node.textContent = text;
        return node;
    }
}
