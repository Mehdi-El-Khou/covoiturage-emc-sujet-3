import { Controller } from '@hotwired/stimulus';

/*
 * Menu déroulant basé sur <details> : il fonctionne sans JavaScript, ce
 * contrôleur ajoute seulement la fermeture au clic extérieur et à la touche Échap.
 */
export default class extends Controller {
    connect() {
        this.onClick = (event) => {
            if (!this.element.contains(event.target)) {
                this.element.open = false;
            }
        };
        this.onKey = (event) => {
            if (event.key === 'Escape') {
                this.element.open = false;
            }
        };
        document.addEventListener('click', this.onClick);
        document.addEventListener('keydown', this.onKey);
    }

    disconnect() {
        document.removeEventListener('click', this.onClick);
        document.removeEventListener('keydown', this.onKey);
    }
}
