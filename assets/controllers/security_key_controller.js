import { Controller } from '@hotwired/stimulus';

/*
 * "Log in with Security Key" (templates/login/show.html.twig). The browser allows a Security Key only in a secure context
 * and on the domain it was read for; at any other address the button gives way to a note saying where the key works.
 *
 * <div data-controller="security-key" data-security-key-url-value="…" data-security-key-domain-value="…">
 *     <button data-security-key-target="button" data-action="security-key#logIn" hidden>Log in with Security Key</button>
 *     <p data-security-key-target="unavailable" hidden>…</p>
 *     <p data-security-key-target="message" role="alert"></p>
 * </div>
 */
export default class extends Controller {
    static targets = ['button', 'unavailable', 'message'];
    static values = { url: String, domain: String, rejected: String, cancelled: String, unreachable: String };

    connect() {
        const available = window.isSecureContext && 'credentials' in navigator && location.hostname === this.domainValue;
        this.buttonTarget.hidden = !available;
        this.unavailableTarget.hidden = available;
    }

    async logIn() {
        this.buttonTarget.disabled = true;
        this.messageTarget.textContent = '';
        try {
            const target = await this.#send(await this.#touch(await this.#challenge()));
            if (target) {
                location.assign(target);
                return;
            }
            this.messageTarget.textContent = this.rejectedValue;
        } catch (error) {
            this.messageTarget.textContent = error instanceof DOMException
                // The browser deliberately does not distinguish these cases (NotAllowedError).
                ? this.cancelledValue
                : this.unreachableValue;
        }
        this.buttonTarget.disabled = false;
    }

    async #challenge() {
        const response = await fetch(this.urlValue, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        return response.json();
    }

    #touch({ challenge, rpId, credentialId, userVerification, timeout }) {
        return navigator.credentials.get({
            publicKey: {
                challenge: decode(challenge),
                rpId,
                userVerification,
                timeout,
                // Without this the browser also offers a phone and Windows Hello.
                hints: ['security-key'],
                allowCredentials: [{ type: 'public-key', id: decode(credentialId), transports: ['usb'] }],
            },
        });
    }

    /** @returns {Promise<string|null>} return address; null when the application rejected the answer */
    async #send({ rawId, response: { clientDataJSON, authenticatorData, signature } }) {
        const response = await fetch(this.urlValue, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                id: encode(rawId),
                clientDataJSON: encode(clientDataJSON),
                authenticatorData: encode(authenticatorData),
                signature: encode(signature),
            }),
        });
        if (response.status === 422) {
            return null;
        }
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        return (await response.json()).location;
    }
}

function decode(base64url) {
    return Uint8Array.from(atob(base64url.replaceAll('-', '+').replaceAll('_', '/')), (char) => char.charCodeAt(0));
}

function encode(buffer) {
    return btoa(String.fromCharCode(...new Uint8Array(buffer))).replaceAll('+', '-').replaceAll('/', '_').replaceAll('=', '');
}
