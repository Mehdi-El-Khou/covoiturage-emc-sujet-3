import { Controller } from '@hotwired/stimulus';

/* Bascule le champ mot de passe entre masqué et visible. */
export default class extends Controller {
    static targets = ['input', 'button'];

    toggle() {
        const visible = this.inputTarget.type === 'password';
        this.inputTarget.type = visible ? 'text' : 'password';
        const label = visible ? this.buttonTarget.dataset.hide : this.buttonTarget.dataset.show;
        this.buttonTarget.textContent = label;
        this.buttonTarget.setAttribute('aria-pressed', visible ? 'true' : 'false');
        this.buttonTarget.setAttribute('aria-label', label);
    }
}
