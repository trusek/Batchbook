import { Controller } from '@hotwired/stimulus';

/*
 * Dialog „Zgłoś uwagę” (templates/feedback/_dialog.html.twig): otwiera go jako modalny i zamyka.
 * Esc i powrót fokusu do przycisku obsługuje sam <dialog>. Po zamknięciu dialogu z wynikiem
 * (założone issue) ramka wraca do pustego formularza, żeby można było zgłosić kolejną uwagę.
 *
 * <div data-controller="feedback">
 *     <button data-action="feedback#open">Zgłoś uwagę</button>
 *     <dialog data-feedback-target="dialog" data-action="close->feedback#reset">
 *         <turbo-frame data-feedback-target="frame">…</turbo-frame>
 *     </dialog>
 * </div>
 */
export default class extends Controller {
    static targets = ['dialog', 'frame'];

    connect() {
        this.initialContent = this.frameTarget.innerHTML;

        // Strona z odpowiedzią na zgłoszenie (bez ramki Turbo) ma dialog otwarty atrybutem open: pokaż go jako modalny.
        if (this.dialogTarget.open) {
            this.dialogTarget.close();
            this.dialogTarget.showModal();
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

    reset() {
        if (this.frameTarget.querySelector('[data-feedback-done]')) {
            this.frameTarget.innerHTML = this.initialContent;
        }
    }
}
