import Plugin from 'src/plugin-system/plugin.class';
import ApplePayProvider from './providers/apple-pay.provider';
import BnplFingerprintProvider from './providers/bnpl-fingerprint.provider';
import CardProvider from './providers/card.provider';
import GooglePayProvider from './providers/google-pay.provider';

// Payment methods without a provider (e.g. SEPA, PayPal) need nothing in the browser and submit directly.
const PROVIDERS = {
    pcp_card: CardProvider,
    pcp_apple_pay: ApplePayProvider,
    pcp_google_pay: GooglePayProvider,
    pcp_secured_invoice: BnplFingerprintProvider,
    pcp_secured_direct_debit: BnplFingerprintProvider
};

/**
 * Checkout flow shared by all PAYONE payment methods: keeps the order button locked until the payment method is
 * ready, lets its provider collect a token on submit and then submits the order exactly once.
 *
 * A provider may implement prepare() (load SDKs, check availability), onReady() and authorize() (open the
 * payment sheet and end in submitApproved() or fail()). Only methods with authorize() intercept the submit.
 */
export default class PcpPaymentPlugin extends Plugin {
    init() {
        this.config = JSON.parse(this.el.dataset.pcpPaymentOptions || '{}');
        this.form = document.getElementById(this.el.dataset.pcpForm || 'confirmOrderForm');
        this.button = this.form?.querySelector('[type="submit"]');
        this.error = this.el.querySelector('[data-pcp-error]');
        this.ready = false;
        this.busy = false;
        this.approved = false;
        this.submitted = false;

        if (!this.form || !this.button) {
            return;
        }

        const Provider = PROVIDERS[this.config.method];
        this.provider = Provider ? new Provider(this) : null;

        this.originalDisabled = this.button.disabled;
        this.button.disabled = true;
        this.form.addEventListener('submit', event => this.onSubmit(event), true);

        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                window.location.reload();
            }
        });

        if (this.config.unavailable) {
            this.fail();
            return;
        }

        this.start().catch(() => this.fail());
    }

    async start() {
        if (this.provider?.prepare) {
            await this.provider.prepare();
        }

        this.ready = true;
        this.button.disabled = this.originalDisabled;

        if (this.provider?.onReady) {
            this.provider.onReady();
        }
    }

    onSubmit(event) {
        if (this.submitted) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (this.approved) {
            this.submitted = true;
            window.clearTimeout(this.submitTimeout);
            return;
        }

        if (!this.ready || this.busy) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (!this.form.reportValidity()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (!this.provider?.authorize) {
            this.submitted = true;
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        this.busy = true;
        this.button.disabled = true;
        this.error.hidden = true;
        this.submitTimeout = window.setTimeout(() => this.fail(), this.provider.timeout || 120000);

        try {
            this.provider.authorize();
        } catch {
            this.fail();
        }
    }

    async post(url, payload = {}) {
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 25000);

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'X-Pcp-Csrf': this.config.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            });

            if (!response.ok) {
                throw new Error('Payment request failed');
            }

            return await response.json();
        } finally {
            window.clearTimeout(timeout);
        }
    }

    loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            const timeout = window.setTimeout(() => {
                script.remove();
                reject(new Error('Payment script timed out'));
            }, 30000);

            script.src = src;

            script.onload = () => {
                window.clearTimeout(timeout);
                resolve();
            };

            script.onerror = () => {
                window.clearTimeout(timeout);
                reject(new Error('Payment script failed'));
            };

            document.head.appendChild(script);
        });
    }

    async withTimeout(promise) {
        let timer;

        try {
            return await Promise.race([
                promise,
                new Promise((resolve, reject) => {
                    timer = window.setTimeout(
                        () => reject(new Error('Payment form timed out')),
                        30000,
                    );
                })
            ]);
        } finally {
            window.clearTimeout(timer);
        }
    }

    hidden(key, value) {
        let input = this.el.querySelector(`[name="pcpPayment[${key}]"]`);

        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = `pcpPayment[${key}]`;
            input.setAttribute('form', this.form.id);
            this.el.appendChild(input);
        }

        input.value = value;
    }

    submitApproved() {
        if (!this.busy || this.submitted) {
            return;
        }

        window.clearTimeout(this.submitTimeout);

        if (!this.form.reportValidity()) {
            this.fail();
            return;
        }

        this.approved = true;
        this.button.disabled = this.originalDisabled;
        this.form.requestSubmit(this.button);
    }

    fail() {
        if (this.submitted) {
            return;
        }

        window.clearTimeout(this.submitTimeout);

        this.busy = false;
        this.approved = false;

        if (this.button) {
            this.button.disabled = !this.ready || this.originalDisabled;
        }

        if (this.error) {
            this.error.hidden = false;
        }

        ['paymentProcessingToken', 'walletToken', 'cardScheme', 'walletNetwork'].forEach(key => {
            const field = this.el.querySelector(`[name="pcpPayment[${key}]"]`);

            if (field) {
                field.value = '';
            }
        });
    }
}
