import { Controller } from '@hotwired/stimulus';

/*
 * Dialog „Zgłoś uwagę” (templates/feedback/_dialog.html.twig): otwiera go jako modalny i zamyka.
 * Esc i powrót fokusu do przycisku obsługuje sam <dialog>.
 *
 * Gdy odpowiedź podmieni zawartość ramki, fokus przechodzi na pierwsze błędne pole albo na komunikat
 * ([data-feedback-focus]); inaczej zostałby na <body>. Po zamknięciu dialogu z wynikiem (założone issue)
 * kontroler usuwa komunikat i odkrywa pusty formularz wysłany razem z nim, żeby zgłosić kolejną uwagę.
 *
 * <div data-controller="feedback">
 *     <button data-action="feedback#open">Zgłoś uwagę</button>
 *     <dialog data-feedback-target="dialog" data-action="close->feedback#reset">
 *         <turbo-frame data-feedback-target="frame" data-action="turbo:frame-render->feedback#focusOutcome">…</turbo-frame>
 *     </dialog>
 * </div>
 */
export default class extends Controller {
    static targets = ['dialog', 'frame'];

    connect() {
        // Strona z odpowiedzią na zgłoszenie (bez ramki Turbo) ma dialog otwarty atrybutem open: pokaż go jako modalny.
        if (this.dialogTarget.open) {
            this.dialogTarget.close();
            this.dialogTarget.showModal();
            this.focusOutcome();
        }
    }

    open() {
        if (!this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    close() {
        this.dialogTarget.close();
    }

    focusOutcome() {
        const target = this.frameTarget.querySelector('[aria-invalid="true"]')
            ?? this.frameTarget.querySelector('[data-feedback-focus]')
            ?? this.frameTarget.querySelector('textarea, input:not([type="hidden"])');
        target?.focus();
    }

    reset() {
        const done = this.frameTarget.querySelector('[data-feedback-done]');
        if (done) {
            done.remove();
            this.frameTarget.querySelector('[data-feedback-form]').hidden = false;
        }
    }
}
