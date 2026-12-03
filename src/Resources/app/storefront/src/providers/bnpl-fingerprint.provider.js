import { PCPFingerprintingTokenizer } from 'pcp-client-javascript-sdk';

/**
 * Secured invoice and secured direct debit: Payla's device fingerprint is collected while the page loads; the
 * order itself is submitted like any other form.
 */
export default class BnplFingerprintProvider {
    constructor(checkout) {
        this.checkout = checkout;
    }

    async prepare() {
        const checkout = this.checkout;
        const extra = checkout.config.extra;

        if (!extra.paylaPartnerId || !extra.paylaMerchantId) {
            throw new Error('Fingerprinting not configured');
        }

        const tokenizer = await checkout.withTimeout(
            PCPFingerprintingTokenizer.create(
                '#pcp-fingerprint',
                checkout.config.mode === 'test' ? 't' : 'p',
                extra.paylaPartnerId,
                extra.paylaMerchantId,
            ),
        );

        checkout.hidden('deviceToken', tokenizer.getSnippetToken());
    }
}