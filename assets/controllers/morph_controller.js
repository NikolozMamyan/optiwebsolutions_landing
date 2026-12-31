import { Controller } from '@hotwired/stimulus';

const wait = duration => new Promise(resolve => setTimeout(resolve, duration));

/* stimulusFetch: 'lazy' */
/** Un tableur qui devient une application : chaque cellule rejoint sa place dans la fiche. */
export default class extends Controller {
    static targets = ['tab', 'window', 'panel', 'mode'];

    connect() {
        this.index = 0;
        this.still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.observer = new IntersectionObserver(async ([entry]) => {
            if (!entry.isIntersecting) return;
            this.observer.disconnect();
            await wait(1300);
            if (!this.touched && this.element.isConnected) this.go('app');
        }, { threshold: .55 });
        this.observer.observe(this.windowTarget);
    }

    disconnect() {
        this.observer.disconnect();
    }

    show({ params }) {
        this.touched = true;
        this.go(params.mode);
    }

    /** Un nouvel exemple repart toujours du fichier, puis se transforme. */
    async pick({ currentTarget }) {
        const index = this.tabTargets.indexOf(currentTarget);
        if (index === this.index || this.busy) return;
        this.touched = true;
        this.index = index;
        this.tabTargets.forEach((tab, position) => tab.setAttribute('aria-pressed', String(position === index)));
        this.panelTargets.forEach((panel, position) => { panel.hidden = position !== index; });
        this.mark('sheet');
        this.windowTarget.animate([{ opacity: .3 }, { opacity: 1 }], 260);
        this.busy = true;
        await wait(this.still ? 0 : 900);
        this.busy = false;
        this.go('app');
    }

    async go(mode) {
        if (this.busy || this.element.dataset.mode === mode) return;
        if (this.still) return this.mark(mode);
        this.busy = true;
        if (mode === 'app') {
            this.element.classList.add('is-scanning');
            await wait(850);
        }
        const panel = this.panelTargets[this.index];
        const cells = [...panel.querySelectorAll('.morph-cell')];
        const before = cells.map(cell => cell.getBoundingClientRect());
        const height = this.windowTarget.offsetHeight;
        this.mark(mode);
        this.element.classList.remove('is-scanning');
        const easing = 'cubic-bezier(.22, 1, .36, 1)';
        this.windowTarget.animate([{ height: `${height}px` }, { height: `${this.windowTarget.offsetHeight}px` }], { duration: 750, easing });
        const moves = cells.map((cell, index) => {
            const from = before[index];
            const to = cell.getBoundingClientRect();
            if (!from.width || !to.width) return null;
            return cell.animate([{ transform: `translate(${from.left - to.left}px, ${from.top - to.top}px)` }, { transform: 'none' }], { duration: 800, delay: index * 28, easing, fill: 'backwards' }).finished;
        });
        await Promise.allSettled(moves);
        this.busy = false;
    }

    mark(mode) {
        this.element.dataset.mode = mode;
        this.modeTargets.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.morphModeParam === mode)));
    }
}
