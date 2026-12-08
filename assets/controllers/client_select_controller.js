import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['select', 'preview'];

    show() {
        this.previewTarget.textContent = this.selectTarget.selectedOptions[0]?.dataset.address ?? '';
    }
}
