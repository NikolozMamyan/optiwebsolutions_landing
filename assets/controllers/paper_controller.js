import { Controller } from '@hotwired/stimulus';

const WIDTH = 680;

/** Feuille A4 : le document garde ses proportions et se réduit à la largeur disponible. */
export default class extends Controller {
    static targets = ['frame'];

    connect() {
        this.observer = new ResizeObserver(() => this.scale());
        this.observer.observe(this.element);
        if (this.frameTarget.contentDocument?.readyState === 'complete') this.fit();
    }

    disconnect() {
        this.observer.disconnect();
    }

    fit() {
        const body = this.frameTarget.contentDocument?.body;
        if (!body?.childElementCount) return;
        this.frameTarget.style.width = `${WIDTH}px`;
        this.frameTarget.style.height = `${Math.max(860, body.scrollHeight + 50)}px`;
        this.scale();
        this.element.classList.add('is-ready');
    }

    scale() {
        const style = getComputedStyle(this.element);
        const room = this.element.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        const ratio = room / WIDTH;
        this.frameTarget.style.transform = `scale(${ratio})`;
        this.frameTarget.style.marginBottom = `${(ratio - 1) * this.frameTarget.offsetHeight}px`;
    }
}
