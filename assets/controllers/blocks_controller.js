import { Controller } from '@hotwired/stimulus';

// The rounded blocks of the background light up around the pointer.
export default class extends Controller {
    connect() {
        if (!window.matchMedia('(hover: hover) and (prefers-reduced-motion: no-preference)').matches) return;
        this.field = this.element.querySelector('.intro-blocks');
        this.move = event => {
            cancelAnimationFrame(this.frame);
            this.frame = requestAnimationFrame(() => {
                const box = this.field.getBoundingClientRect();
                this.field.style.setProperty('--mx', `${event.clientX - box.left}px`);
                this.field.style.setProperty('--my', `${event.clientY - box.top}px`);
            });
        };
        this.element.addEventListener('pointermove', this.move, { passive: true });
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
        if (this.move) this.element.removeEventListener('pointermove', this.move);
    }
}
