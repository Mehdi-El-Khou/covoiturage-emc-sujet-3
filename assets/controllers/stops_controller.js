import { Controller } from '@hotwired/stimulus';

/*
 * Liste des étapes du formulaire « publier un trajet » : ajout, retrait et
 * numérotation. Les lignes ajoutées sont créées à partir du prototype fourni
 * par Symfony (CollectionType), où « __name__ » est remplacé par un indice.
 *
 * Pour chaque tronçon (étape précédente -> étape), le contrôleur demande un
 * prix conseillé au serveur (modèle d'IA, sinon estimation au kilomètre).
 * Le conducteur reste maître du prix : il peut appliquer la suggestion, la
 * ignorer ou saisir son propre montant, qui n'est alors jamais écrasé.
 */
export default class extends Controller {
    static targets = ['list', 'row', 'template'];
    static values = {
        index: Number,
        min: { type: Number, default: 2 },
        max: { type: Number, default: 8 },
        suggestUrl: String,
        priceTemplate: String,
        label: String,
        range: String,
        apply: String,
        applied: String,
        distance: String,
        sourceModel: String,
        sourceEstimate: String,
    };

    connect() {
        this.requests = new WeakMap();
        this.listeners = new WeakMap();
        this.timer = null;
        this.onForm = (event) => this.formChanged(event);
        this.element.closest('form')?.addEventListener('change', this.onForm);

        this.refresh();
    }

    disconnect() {
        this.element.closest('form')?.removeEventListener('change', this.onForm);
        clearTimeout(this.timer);
    }

    add() {
        if (this.rowTargets.length >= this.maxValue) {
            return;
        }

        const html = this.templateTarget.innerHTML.replaceAll('__name__', String(this.indexValue));
        this.indexValue += 1;
        this.listTarget.insertAdjacentHTML('beforeend', html);
        this.refresh();

        const added = this.rowTargets[this.rowTargets.length - 1];
        added.querySelector('select, input')?.focus();
    }

    remove(event) {
        if (this.rowTargets.length <= this.minValue) {
            return;
        }

        event.currentTarget.closest('[data-stops-target="row"]').remove();
        this.refresh();
    }

    refresh() {
        const rows = this.rowTargets;

        rows.forEach((row, position) => {
            row.querySelector('[data-stops-number]').textContent = String(position + 1);

            // Le départ n'a pas de « prix depuis l'étape précédente ».
            const price = row.querySelector('[data-stops-price]');
            price.hidden = position === 0;
            if (position === 0) {
                const input = price.querySelector('input');
                if (input) {
                    input.value = '0';
                }
            }

            row.querySelector('[data-stops-remove]').hidden = rows.length <= this.minValue;
        });

        this.queueSuggestions();
    }

    // ----- Prix conseillé ---------------------------------------------------

    /** Un champ du formulaire a changé : ville, heure, places ou prix. */
    formChanged(event) {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        const priceInput = target.closest('[data-stops-price]')?.querySelector('input');
        if (priceInput === target) {
            // Le conducteur a saisi son propre prix : on ne l'écrase plus.
            target.dataset.touched = '1';
            delete target.dataset.suggested;
            return;
        }

        if (target.closest('[data-stops-target="row"]') || target.name?.endsWith('[seatsTotal]')) {
            this.queueSuggestions();
        }
    }

    queueSuggestions() {
        if (!this.suggestUrlValue) {
            return;
        }

        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.suggestAll(), 300);
    }

    suggestAll() {
        const rows = this.rowTargets;
        const seats = this.element.closest('form')?.querySelector('[name$="[seatsTotal]"]')?.value || '3';

        rows.forEach((row, position) => {
            if (position === 0) {
                this.hideHint(row);
                return;
            }

            const previous = rows[position - 1];
            const from = previous.querySelector('select')?.value;
            const to = row.querySelector('select')?.value;
            const time = previous.querySelector('input[type="datetime-local"]')?.value;

            if (!from || !to || from === to) {
                this.hideHint(row);
                return;
            }

            // Suggestion facultative : fetchSuggestion gère lui-même ses erreurs.
            void this.fetchSuggestion(row, { from, to, seats, time: time || '' });
        });
    }

    async fetchSuggestion(row, params) {
        this.requests.get(row)?.abort();
        const controller = new AbortController();
        this.requests.set(row, controller);

        const query = new URLSearchParams(params);
        try {
            const response = await fetch(`${this.suggestUrlValue}?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok) {
                this.hideHint(row);
                return;
            }
            this.showHint(row, await response.json());
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.hideHint(row);
            }
        }
    }

    showHint(row, suggestion) {
        const hint = row.querySelector('[data-stops-hint]');
        const input = row.querySelector('[data-stops-price] input');
        if (!hint || !input) {
            return;
        }

        const money = (amount) => this.priceTemplateValue.replace('%amount%', String(amount));

        // Prix vide, à 0 ou rempli par une suggestion précédente : on le met à jour.
        const untouched = input.dataset.touched !== '1';
        const blank = input.value === '' || input.value === '0';
        const wasSuggested = input.dataset.suggested === '1';
        if (untouched && (blank || wasSuggested)) {
            input.value = String(suggestion.price);
            input.dataset.suggested = '1';
        }

        const source = suggestion.source === 'model' ? this.sourceModelValue : this.sourceEstimateValue;
        const range = this.rangeValue.replace('%low%', String(suggestion.low)).replace('%high%', String(suggestion.high));
        const distance = this.distanceValue.replace('%km%', String(suggestion.distanceKm));

        hint.replaceChildren();

        const title = document.createElement('strong');
        title.textContent = `${this.labelValue} : ${money(suggestion.price)}`;

        const details = document.createElement('span');
        details.className = 'price-hint-details';
        details.textContent = `${range} · ${distance} · ${source}`;

        const apply = document.createElement('button');
        apply.type = 'button';
        apply.className = 'btn btn-ghost btn-sm';
        apply.textContent = input.value === String(suggestion.price) ? this.appliedValue : this.applyValue;
        apply.disabled = input.value === String(suggestion.price);
        apply.addEventListener('click', () => {
            input.value = String(suggestion.price);
            input.dataset.suggested = '1';
            delete input.dataset.touched;
            apply.textContent = this.appliedValue;
            apply.disabled = true;
        });

        // Si le conducteur modifie le prix à la main, le bouton redevient actif.
        // Un seul écouteur par champ : l'ancien est retiré à chaque nouvelle suggestion.
        const previousListener = this.listeners.get(input);
        if (previousListener) {
            input.removeEventListener('input', previousListener);
        }
        const listener = () => {
            const same = input.value === String(suggestion.price);
            apply.disabled = same;
            apply.textContent = same ? this.appliedValue : this.applyValue;
        };
        this.listeners.set(input, listener);
        input.addEventListener('input', listener);

        hint.append(title, details, apply);
        hint.hidden = false;
    }

    hideHint(row) {
        const hint = row.querySelector('[data-stops-hint]');
        if (hint) {
            hint.hidden = true;
            hint.replaceChildren();
        }
    }
}
