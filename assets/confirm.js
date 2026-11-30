import * as Turbo from '@hotwired/turbo';

/**
 * Remplace window.confirm() de Turbo par une modale intégrée au design.
 * Attributs optionnels sur le formulaire :
 *   data-confirm-title, data-confirm-ok, data-confirm-cancel, data-confirm-tone
 */
Turbo.config.forms.confirm = (message, element) => showConfirm(message, element);

let dialog = null;
let resolvePending = null;
let closing = false;

function showConfirm(message, element) {
    const root = ensureDialog();
    const title = element?.getAttribute('data-confirm-title') || message;
    const detail = element?.getAttribute('data-confirm-title') ? message : '';
    const okLabel = element?.getAttribute('data-confirm-ok') || 'OK';
    const cancelLabel = element?.getAttribute('data-confirm-cancel') || 'Cancel';
    const tone = element?.getAttribute('data-confirm-tone') || 'danger';

    closing = false;
    root.dataset.tone = tone;
    root.querySelector('[data-confirm-title]').textContent = title;
    const detailEl = root.querySelector('[data-confirm-detail]');
    detailEl.textContent = detail;
    detailEl.hidden = detail.trim() === '';
    root.querySelector('[data-confirm-ok]').textContent = okLabel;
    root.querySelector('[data-confirm-cancel]').textContent = cancelLabel;

    root.hidden = false;
    requestAnimationFrame(() => {
        root.classList.add('is-open');
        root.querySelector('[data-confirm-cancel]')?.focus();
    });

    return new Promise((resolve) => {
        resolvePending = resolve;
    });
}

function close(answer) {
    if (!dialog || closing) {
        return;
    }
    closing = true;

    const resolve = resolvePending;
    resolvePending = null;
    dialog.classList.remove('is-open');

    window.setTimeout(() => {
        if (dialog) {
            dialog.hidden = true;
        }
        closing = false;
        if (typeof resolve === 'function') {
            resolve(Boolean(answer));
        }
    }, 180);
}

function ensureDialog() {
    if (dialog) {
        return dialog;
    }

    dialog = document.createElement('div');
    dialog.className = 'confirm-overlay';
    dialog.hidden = true;
    dialog.setAttribute('role', 'presentation');

    dialog.innerHTML = `
        <div class="confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-detail">
            <div class="confirm-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 8v5"></path>
                    <path d="M12 16h.01"></path>
                </svg>
            </div>
            <h2 class="confirm-title" id="confirm-title" data-confirm-title></h2>
            <p class="confirm-detail" id="confirm-detail" data-confirm-detail></p>
            <div class="confirm-actions">
                <button type="button" class="btn btn-ghost" data-confirm-cancel></button>
                <button type="button" class="btn btn-danger confirm-ok" data-confirm-ok></button>
            </div>
        </div>
    `;

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            close(false);
        }
    });
    dialog.querySelector('[data-confirm-cancel]').addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        close(false);
    });
    dialog.querySelector('[data-confirm-ok]').addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        close(true);
    });
    document.addEventListener('keydown', (event) => {
        if (!dialog || dialog.hidden || !dialog.classList.contains('is-open')) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            close(false);
        }
    });

    document.body.appendChild(dialog);
    return dialog;
}
