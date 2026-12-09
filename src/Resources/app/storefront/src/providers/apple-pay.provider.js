/**
 * Apple Pay through ApplePaySession: native in Safari, via Apple's JS SDK (QR code for the iPhone) in Chrome and
 * Firefox. The shop server validates the merchant session with the uploaded merchant identity certificate.
 */
export default class ApplePayProvider {
    constructor(checkout) {
        this.checkout = checkout;
    }

    async prepare() {
        if (!window.ApplePaySession || !window.ApplePaySession.canMakePayments()) {
            throw new Error('Apple Pay unavailable');
        }
    }

    onReady() {
        const checkout = this.checkout;
        const appleButton = document.querySelector('[data-pcp-apple-pay-button]');

        if (!appleButton) {
            return;
        }

        // The hidden submit button keeps its disabled state, so the Apple button follows the usual checkout rules.
        checkout.button.hidden = true;
        appleButton.hidden = false;
        appleButton.addEventListener('click', () => {
            if (!checkout.button.disabled) {
                checkout.form.requestSubmit(checkout.button);
            }
        });
    }

    authorize() {
        const checkout = this.checkout;
        const config = checkout.config;
        const session = new window.ApplePaySession(3, {
            countryCode: config.countryCode,
            currencyCode: config.currency,
            supportedNetworks: config.extra.supportedNetworks || ['visa', 'masterCard', 'girocard'],
            merchantCapabilities: ['supports3DS'],
            total: {
                label: config.extra.displayName || document.title,
                amount: (config.amount / 100).toFixed(2)
            }
        });

        session.onvalidatemerchant = event => checkout.post(config.appleMerchantUrl, {
            validationUrl: event.validationURL
        })
            .then(merchantSession => session.completeMerchantValidation(merchantSession))
            .catch(() => {
                session.abort();
                checkout.fail();
            });

        session.onpaymentauthorized = event => {
            if (!checkout.busy || checkout.submitted) {
                session.completePayment(window.ApplePaySession.STATUS_FAILURE);
                return;
            }

            if (!checkout.form.reportValidity()) {
                session.completePayment(window.ApplePaySession.STATUS_FAILURE);
                checkout.fail();
                return;
            }

            checkout.hidden('walletToken', JSON.stringify(event.payment.token.paymentData));
            checkout.hidden('walletNetwork', event.payment.token.paymentMethod?.network || '');

            session.completePayment(window.ApplePaySession.STATUS_SUCCESS);
            checkout.submitApproved();
        };

        session.oncancel = () => checkout.fail();

        try {
            session.begin();
        } catch {
            checkout.fail();
        }
    }
}
