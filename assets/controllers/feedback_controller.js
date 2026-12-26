import { Controller } from '@hotwired/stimulus';

/*
 * The "Report feedback" dialog (templates/feedback/_dialog.html.twig).
 * <dialog> itself handles Esc and returning focus to the button.
 *
 * When a response replaces the content of the frame, focus moves to the first invalid field or to the message
 * ([data-feedback-focus]); otherwise it would stay on <body>. After the dialog is closed with a result (issue created),
 * the controller removes the message and reveals the empty form sent along with it, for reporting more feedback.
 *
 * <div data-controller="feedback">
 *     <button data-action="feedback#open">Report feedback</button>
 *     <dialog data-feedback-target="dialog" data-action="close->feedback#reset">
 *         <turbo-frame data-feedback-target="frame" data-action="turbo:frame-render->feedback#focusOutcome">…</turbo-frame>
 *     </dialog>
 * </div>
 */
export default class extends Controller {
    static targets = ['dialog', 'frame'];

    connect() {
        // The page with the response to a report (no Turbo frame) has the dialog opened by the open
        // attribute: show it as modal.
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
