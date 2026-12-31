import { Controller } from '@hotwired/stimulus';

// Spreadsheet to application: plays once when seen, then the visitor drives it.
export default class extends Controller {
    static targets = ['switch', 'order', 'count', 'toast'];

    connect() {
        this.timers = [];
        this.start = this.orderTargets.map(order => Number(order.dataset.lane));
        this.reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (this.reduced || !('IntersectionObserver' in window)) return this.show('app');

        this.show('sheet');
        this.observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            this.observer.disconnect();
            this.later(1700, () => this.assemble());
        }, { threshold: .35 });
        this.observer.observe(this.element.querySelector('.scene-stage'));
    }

    disconnect() {
        this.observer?.disconnect();
        this.clear();
    }

    choose({ currentTarget }) {
        this.observer?.disconnect();
        this.clear();
        const mode = currentTarget.dataset.mode;
        if (mode === this.element.dataset.mode) return;
        if (mode === 'sheet' || this.reduced) this.show(mode);
        else this.assemble();
    }

    assemble() {
        this.show('lift');
        this.later(620, () => this.show('app'));
        this.later(1700, () => this.element.classList.add('is-live'));
        this.later(2500, () => this.move(this.orderTargets[0]));
    }

    show(mode) {
        this.element.dataset.mode = mode;
        this.element.classList.remove('is-live');
        this.toastTarget.classList.remove('is-shown');
        this.switchTargets.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mode === (mode === 'sheet' ? 'sheet' : 'app'))));
        this.orderTargets.forEach((order, index) => {
            order.disabled = mode !== 'app';
            if (mode === 'sheet') order.dataset.lane = this.start[index];
        });
        this.place();
    }

    advance({ currentTarget }) {
        this.clear();
        this.element.classList.add('is-live');
        this.move(currentTarget);
    }

    move(order) {
        const lane = (Number(order.dataset.lane) + 1) % 3;
        order.dataset.lane = lane;
        order.dataset.moved = Date.now();
        this.place();
        if (lane !== 1) return this.toastTarget.classList.remove('is-shown');
        this.toastTarget.textContent = this.toastTarget.dataset.text;
        this.toastTarget.classList.add('is-shown');
        this.later(2600, () => this.toastTarget.classList.remove('is-shown'));
    }

    place() {
        const rows = [0, 0, 0];
        [...this.orderTargets].sort((a, b) => (a.dataset.moved ?? 0) - (b.dataset.moved ?? 0)).forEach(order => {
            order.style.setProperty('--lane', order.dataset.lane);
            order.style.setProperty('--row', rows[order.dataset.lane]++);
        });
        this.countTargets.forEach((count, lane) => { count.textContent = rows[lane]; });
    }

    later(delay, action) {
        this.timers.push(setTimeout(action, delay));
    }

    clear() {
        this.timers.forEach(clearTimeout);
        this.timers = [];
    }
}
