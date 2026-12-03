import { PCPCreditCardTokenizer } from 'pcp-client-javascript-sdk';

/**
 * Credit card through PAYONE's hosted card form (PCP client SDK).
 */
export default class CardProvider {
    constructor(checkout) {
        this.checkout = checkout;
        // The SDK checks the card data itself, so the customer gets less time than with a wallet sheet.
        this.timeout = 30000;
    }

    async prepare() {
        await this.checkout.withTimeout(this.load());
    }

    async load() {
        const checkout = this.checkout;
        const { token } = await checkout.post(checkout.config.tokenUrl);
        const extra = checkout.config.extra;

        // SDK owns a separate button. The checkout form owns legal validation and order submission.
        this.tokenizeButton = document.createElement('button');
        this.tokenizeButton.type = 'button';
        this.tokenizeButton.hidden = true;
        checkout.el.appendChild(this.tokenizeButton);

        const config = {
            iframe: {
                iframeWrapperId: 'pcp-card',
                width: '100%',
                height: 'auto'
            },
            token,
            mode: checkout.config.mode,
            locale: checkout.config.locale,
            email: checkout.config.email,
            uiConfig: checkout.config.cardUi,
            showCardholderName: extra.showCardholderName !== false,
            customTextConfig: checkout.config.cardText,
            customIconsConfig: checkout.config.cardIcons,
            allowedCardSchemes: extra.allowedCardSchemes,
            submitButton: {
                element: this.tokenizeButton
            },
            tokenizationSuccessCallback: (status, processingToken, details) => {
                if (!checkout.busy || checkout.approved || checkout.submitted || typeof processingToken !== 'string') {
                    return;
                }

                // Do not retain PAN, expiry date or cardholder details returned by the tokenizer.
                checkout.hidden('paymentProcessingToken', processingToken);
                checkout.hidden('cardScheme', this.scheme(details?.cardType));
                checkout.submitApproved();
            },
            tokenizationFailureCallback: () => checkout.fail()
        };

        await PCPCreditCardTokenizer.create(config);
    }

    authorize() {
        this.tokenizeButton.click();
    }

    scheme(value) {
        const normalized = String(value || '').toLowerCase().replace(/[^a-z]/g, '');

        return {
            americanexpress: 'amex',
            mastercard: 'mastercard',
            dinersclub: 'diners'
        }[normalized] || normalized;
    }
}
