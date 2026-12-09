/**
 * Google Pay through Google's Pay API.
 *
 * The token Google returns goes to the shop unchanged; the shop server base64-encodes it for PAYONE
 * (mobilePaymentMethodSpecificInput.encryptedPaymentData, paymentProductId 320).
 */
export default class GooglePayProvider {
    constructor(checkout) {
        this.checkout = checkout;
    }

    async prepare() {
        await this.checkout.withTimeout(this.load());
    }

    async load() {
        const config = this.checkout.config;

        if (!window.google?.payments?.api) {
            await this.checkout.loadScript('https://pay.google.com/gp/p/js/pay.js');
        }

        this.client = new window.google.payments.api.PaymentsClient({
            environment: config.mode === 'test' ? 'TEST' : 'PRODUCTION'
        });

        const method = {
            type: 'CARD',
            parameters: {
                allowedAuthMethods: ['PAN_ONLY', 'CRYPTOGRAM_3DS'],
                allowedCardNetworks: ['VISA', 'MASTERCARD']
            },
            tokenizationSpecification: {
                type: 'PAYMENT_GATEWAY',
                parameters: {
                    gateway: 'payonegmbh',
                    gatewayMerchantId: config.merchantId
                }
            }
        };

        this.request = {
            apiVersion: 2,
            apiVersionMinor: 0,
            allowedPaymentMethods: [method],
            // Google only needs its merchant ID in production, so an empty one is left out.
            merchantInfo: {
                ...(config.extra.merchantId ? { merchantId: config.extra.merchantId } : {}),
                ...(config.extra.merchantName ? { merchantName: config.extra.merchantName } : {})
            },
            transactionInfo: {
                totalPriceStatus: 'FINAL',
                totalPrice: (config.amount / 100).toFixed(2),
                currencyCode: config.currency,
                countryCode: config.countryCode
            }
        };

        const available = await this.client.isReadyToPay({
            apiVersion: 2,
            apiVersionMinor: 0,
            allowedPaymentMethods: [method]
        });

        if (!available.result) {
            throw new Error('Google Pay unavailable');
        }
    }

    onReady() {
        const checkout = this.checkout;
        const container = document.querySelector('[data-pcp-google-pay-button]');

        if (!container) {
            return;
        }

        const extra = checkout.config.extra || {};
        const locale = (document.documentElement.lang || '').slice(0, 2);
        const button = this.client.createButton({
            buttonColor: extra.buttonColor || 'default',
            buttonType: extra.buttonType || 'pay',
            buttonSizeMode: 'fill',
            ...(locale ? { buttonLocale: locale } : {}),
            allowedPaymentMethods: this.request.allowedPaymentMethods,
            // loadPaymentData() needs the click as user gesture: requestSubmit() runs authorize() synchronously.
            onClick: () => {
                if (!checkout.button.disabled) {
                    checkout.form.requestSubmit(checkout.button);
                }
            }
        });

        // The hidden submit button keeps its disabled state, so the Google button follows the usual checkout rules.
        container.replaceChildren(button);
        checkout.button.hidden = true;
        container.hidden = false;
    }

    authorize() {
        this.client.loadPaymentData(this.request)
            .then(data => {
                if (!this.checkout.busy || this.checkout.submitted) {
                    return;
                }

                this.checkout.hidden('walletToken', data.paymentMethodData.tokenizationData.token);
                this.checkout.submitApproved();
            })
            .catch(() => this.checkout.fail());
    }
}
