import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['ring'];

    connect() {
        this.media = window.matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
        this.listeners = new AbortController();
        const options = { signal: this.listeners.signal, passive: true };

        window.addEventListener('pointermove', event => this.move(event), options);
        window.addEventListener('pointerout', event => {
            if (!event.relatedTarget) this.hide();
        }, options);
        window.addEventListener('blur', () => this.hide(), options);
        window.addEventListener('keydown', () => this.hide(), options);
        this.media.addEventListener('change', () => this.hide(), options);
    }

    disconnect() {
        this.listeners.abort();
        this.hide();
    }

    move(event) {
        if (!this.media.matches || event.pointerType !== 'mouse' || event.target.closest('input, textarea, select, dialog[open], [contenteditable]:not([contenteditable="false"])')) {
            this.hide();
            return;
        }

        this.ringTarget.style.transform = `translate3d(${event.clientX}px, ${event.clientY}px, 0) translate(-50%, -50%)`;
        this.ringTarget.classList.toggle('is-hovering', Boolean(event.target.closest('a, button, summary, [role="button"]')));
        document.documentElement.classList.add('has-custom-cursor');
    }

    hide() {
        document.documentElement.classList.remove('has-custom-cursor');
    }
}
