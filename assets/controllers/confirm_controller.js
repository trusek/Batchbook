import { Controller } from '@hotwired/stimulus';

/*
 * <form data-controller="confirm" data-confirm-message-value="Delete?" data-action="submit->confirm#ask">
 */
export default class extends Controller {
    static values = { message: String };

    ask(event) {
        if (!window.confirm(this.messageValue)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }
}
