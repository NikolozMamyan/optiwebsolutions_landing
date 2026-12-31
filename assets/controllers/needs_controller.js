import { Controller } from '@hotwired/stimulus';

// On a computer one scene follows the pointer; on a phone each visible row plays its own.
export default class extends Controller {
    static targets = ['item'];

    connect() {
        this.small = window.matchMedia('(max-width: 760px)');
        this.seen = new Set();
        this.observer = new IntersectionObserver(entries => {
            entries.forEach(({ target, isIntersecting }) => isIntersecting ? this.seen.add(target) : this.seen.delete(target));
            this.play();
        }, { threshold: .4 });
        this.itemTargets.forEach(item => this.observer.observe(item));
        this.refresh = () => this.play();
        this.small.addEventListener('change', this.refresh);
    }

    disconnect() {
        this.observer.disconnect();
        this.small.removeEventListener('change', this.refresh);
    }

    show({ target }) {
        const item = target.closest('.need');
        if (!item || item.classList.contains('is-active')) return;
        this.itemTargets.forEach(other => other.classList.toggle('is-active', other === item));
        this.play();
    }

    play() {
        this.itemTargets.forEach(item => {
            const visible = this.small.matches ? this.seen.has(item) : this.seen.size && item.classList.contains('is-active');
            item.querySelector('.need-stage').classList.toggle('is-playing', Boolean(visible));
        });
    }
}
