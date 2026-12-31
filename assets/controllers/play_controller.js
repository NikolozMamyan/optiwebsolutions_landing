import { Controller } from '@hotwired/stimulus';

// Runs the animation of a block only while it is on screen.
export default class extends Controller {
    static values = { loop: Boolean };

    connect() {
        if (!('IntersectionObserver' in window)) return;
        this.observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) this.element.classList.add('is-playing');
            else if (this.loopValue) this.element.classList.remove('is-playing');
            if (entry.isIntersecting && !this.loopValue) this.observer.disconnect();
        }, { threshold: .25 });
        this.observer.observe(this.element);
    }

    disconnect() {
        this.observer?.disconnect();
    }
}
