import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFile } from 'node:fs/promises';
import { compileFunction } from 'node:vm';
import { Window } from 'happy-dom';

// The checkout core and its providers, concatenated the way the storefront bundle resolves the imports.
const files = [
    'providers/apple-pay.provider.js',
    'providers/bnpl-fingerprint.provider.js',
    'providers/card.provider.js',
    'providers/google-pay.provider.js',
    'pcp-payment.plugin.js'
];
const source = (await Promise.all(files.map((file) => readFile(new URL(`../../src/Resources/app/storefront/src/${file}`, import.meta.url), 'utf8'))))
    .join('\n')
    .replace(/^import [^;]*;\n/gm, '')
    .replace(/export default class/g, 'class');

// setup(window, document) prepares browser APIs such as ApplePaySession before the plugin starts.
async function fixture(t, method = 'pcp_card', { setup, ...overrides } = {}) {
    const window = new Window({ url: 'https://shop.example/checkout/confirm' });
    t.after(() => window.happyDOM.close());
    const document = window.document;
    document.body.innerHTML = '<form id="confirmOrderForm"><button type="submit">Order</button></form><div data-pcp-payment><div data-pcp-error hidden></div><div id="pcp-card"></div></div>';
    const el = document.querySelector('[data-pcp-payment]');
    el.dataset.pcpPaymentOptions = JSON.stringify({ method, csrf: 'session-token', mode: 'test', tokenUrl: '/pcp/token', amount: 1198, currency: 'EUR', countryCode: 'DE', extra: {}, ...overrides });
    const form = document.querySelector('form');
    let submissions = 0, tokenizations = 0, config;
    form.reportValidity = () => true;
    form.requestSubmit = () => {
        if (form.reportValidity() && form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }))) submissions++;
    };
    const fetch = overrides.fetch || (async (url, options) => {
        assert.equal(url, '/pcp/token');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.headers['X-Pcp-Csrf'], 'session-token');
        return { ok: true, json: async () => ({ token: 'ephemeral-jwt' }) };
    });
    const cardSdk = { create: async (options) => {
        config = options;
        options.submitButton.element.onclick = () => { tokenizations++; };
        return {};
    } };
    setup?.(window, document);
    const Base = class { constructor(element) { this.el = element; } };
    const Factory = compileFunction(source + '\nreturn PcpPaymentPlugin;', ['Plugin', 'PCPCreditCardTokenizer', 'PCPFingerprintingTokenizer', 'window', 'document', 'fetch', 'AbortController']);
    const Plugin = Factory(Base, cardSdk, {}, window, document, fetch, AbortController);
    const instance = new Plugin(el);
    instance.init();
    // Flush the SDK/JWT startup promises without waiting for real payment providers.
    await new Promise((resolve) => setImmediate(resolve));
    return { window, document, el, form, instance, get config() { return config; }, get submissions() { return submissions; }, get tokenizations() { return tokenizations; },
        submit: () => form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true })) };
}

test('card tokenizer uses a separate button and submits the checkout exactly once', async (t) => {
    const f = await fixture(t);
    assert.equal(f.instance.ready, true);
    assert.notEqual(f.config.submitButton.element, f.instance.button);
    assert.equal(f.submit(), false);
    assert.equal(f.submit(), false);
    assert.equal(f.tokenizations, 1);
    const details = { cardType: 'Visa', cardNumber: '4111111111111111', expiryDate: '1230', cardholderName: 'Do not persist' };
    f.config.tokenizationSuccessCallback(200, 'processing-token', details);
    f.config.tokenizationSuccessCallback(200, 'processing-token', details);
    assert.equal(f.submissions, 1);
    assert.equal(f.submit(), false);
    assert.equal(f.el.querySelector('[name="pcpPayment[paymentProcessingToken]"]').value, 'processing-token');
    assert.equal(f.el.querySelector('[name="pcpPayment[cardScheme]"]').value, 'visa');
    assert.equal(f.el.innerHTML.includes(details.cardNumber), false);
    assert.equal(f.el.innerHTML.includes(details.cardholderName), false);
});

test('invalid legal fields stop tokenization', async (t) => {
    const f = await fixture(t);
    f.form.reportValidity = () => false;
    assert.equal(f.submit(), false);
    assert.equal(f.tokenizations, 0);
    assert.equal(f.submissions, 0);
});

test('changing legal fields while tokenizing cannot submit the order', async (t) => {
    const f = await fixture(t);
    f.submit();
    f.form.reportValidity = () => false;
    f.config.tokenizationSuccessCallback(200, 'processing-token', { cardType: 'Visa' });
    assert.equal(f.submissions, 0);
    assert.equal(f.el.querySelector('[name="pcpPayment[paymentProcessingToken]"]').value, '');
    assert.equal(f.instance.busy, false);
});

test('SDK failure clears transient payment fields and restores the submit button', async (t) => {
    const f = await fixture(t);
    f.instance.hidden('paymentProcessingToken', 'stale-token');
    f.instance.hidden('walletToken', 'stale-wallet');
    f.submit();
    f.config.tokenizationFailureCallback(400, {});
    assert.equal(f.instance.button.disabled, false);
    assert.equal(f.el.querySelector('[data-pcp-error]').hidden, false);
    assert.equal(f.el.querySelector('[name="pcpPayment[walletToken]"]').value, '');
    assert.equal(f.submissions, 0);
});

test('failed token endpoint keeps the payment form unavailable', async (t) => {
    const f = await fixture(t, 'pcp_card', { fetch: async () => ({ ok: false }) });
    assert.equal(f.instance.ready, false);
    assert.equal(f.instance.button.disabled, true);
    assert.equal(f.submit(), false);
    assert.equal(f.submissions, 0);
});

test('an Apple Pay constructor error is handled without leaving checkout busy', async (t) => {
    const f = await fixture(t, 'pcp_apple_pay', { setup: (window) => {
        window.ApplePaySession = class {
            static canMakePayments() { return true; }
            constructor() { throw new Error('Unavailable device'); }
        };
    } });
    assert.equal(f.submit(), false);
    assert.equal(f.instance.busy, false);
    assert.equal(f.instance.button.disabled, false);
    assert.equal(f.el.querySelector('[data-pcp-error]').hidden, false);
});

test('ordinary SEPA submissions are protected against repeated submits', async (t) => {
    const f = await fixture(t, 'pcp_debit');
    assert.equal(f.submit(), true);
    assert.equal(f.submit(), false);
});

test('Apple Pay fails when legal fields change before authorization', async (t) => {
    let session;
    const f = await fixture(t, 'pcp_apple_pay', { setup: (window) => {
        window.ApplePaySession = class {
            static STATUS_FAILURE = 0;
            static STATUS_SUCCESS = 1;
            static canMakePayments() { return true; }
            constructor() { session = this; }
            begin() {}
            completePayment(result) { this.result = result; }
        };
    } });
    f.submit();
    f.form.reportValidity = () => false;
    session.onpaymentauthorized({ payment: { token: { paymentData: {}, paymentMethod: { network: 'Visa' } } } });
    assert.equal(session.result, f.window.ApplePaySession.STATUS_FAILURE);
    assert.equal(f.submissions, 0);
    assert.equal(f.instance.busy, false);
    assert.equal(f.el.querySelector('[name="pcpPayment[walletToken]"]'), null);
});

test('The card form gets the custom texts and no Click to Pay, which PCP does not offer', async (t) => {
    // Profiles saved before Click to Pay was removed may still carry its data.
    const f = await fixture(t, 'pcp_card', { extra: { enableCTP: true, merchantPresentationName: 'Test shop' }, cardText: { de: { labels: { cardNumber: 'Kartennummer' } } } });
    assert.equal(f.config.CTPConfig, undefined);
    assert.equal(f.config.customTextConfig.de.labels.cardNumber, 'Kartennummer');
});

test('Apple Pay replaces the submit button with Apple\'s button once it is ready', async (t) => {
    let begun = 0;
    const f = await fixture(t, 'pcp_apple_pay', { setup: (window, document) => {
        document.querySelector('form').insertAdjacentHTML('beforeend', '<apple-pay-button data-pcp-apple-pay-button hidden></apple-pay-button>');
        window.ApplePaySession = class {
            static canMakePayments() { return true; }
            begin() { begun++; }
        };
    } });
    const appleButton = f.document.querySelector('[data-pcp-apple-pay-button]');
    assert.equal(f.instance.button.hidden, true);
    assert.equal(appleButton.hidden, false);
    appleButton.click();
    assert.equal(begun, 1);
    assert.equal(f.instance.busy, true);
    assert.equal(f.submissions, 0);
});

test('Apple\'s button stays hidden when Apple Pay is unavailable', async (t) => {
    const f = await fixture(t, 'pcp_apple_pay');
    f.form.insertAdjacentHTML('beforeend', '<apple-pay-button data-pcp-apple-pay-button hidden></apple-pay-button>');
    assert.equal(f.document.querySelector('[data-pcp-apple-pay-button]').hidden, true);
    assert.equal(f.instance.button.hidden, false);
    assert.equal(f.el.querySelector('[data-pcp-error]').hidden, false);
});

function googlePay(window, { ready = true, token = '{"protocolVersion":"ECv2"}' } = {}) {
    const google = { requests: [] };
    window.google = { payments: { api: { PaymentsClient: class {
        constructor(options) { google.environment = options.environment; }
        async isReadyToPay() { return { result: ready }; }
        createButton(options) {
            google.buttonOptions = options;
            const button = window.document.createElement('button');
            button.type = 'button';
            button.onclick = options.onClick;
            return button;
        }
        loadPaymentData(request) {
            google.requests.push(request);
            return new Promise((resolve) => { google.approve = () => resolve({ paymentMethodData: { tokenizationData: { token } } }); });
        }
    } } } };

    return google;
}

test('Google Pay tokenizes for PAYONE and leaves an empty Google merchant ID out', async (t) => {
    let google;
    const f = await fixture(t, 'pcp_google_pay', {
        merchantId: 'P1_12345_1234567',
        extra: { merchantId: '', merchantName: 'Test shop' },
        setup: (window) => { google = googlePay(window); }
    });
    assert.equal(f.instance.ready, true);
    assert.equal(google.environment, 'TEST');
    assert.equal(f.submit(), false);
    const [request] = google.requests;
    assert.deepEqual(request.allowedPaymentMethods[0].tokenizationSpecification.parameters, { gateway: 'payonegmbh', gatewayMerchantId: 'P1_12345_1234567' });
    assert.deepEqual(request.merchantInfo, { merchantName: 'Test shop' });
    assert.equal(request.transactionInfo.totalPrice, '11.98');
    google.approve();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(f.el.querySelector('[name="pcpPayment[walletToken]"]').value, '{"protocolVersion":"ECv2"}');
    assert.equal(f.submissions, 1);
});

test('Google Pay sends the Google merchant ID once it is configured', async (t) => {
    let google;
    const f = await fixture(t, 'pcp_google_pay', {
        extra: { merchantId: 'BCR2DN4T000000', merchantName: 'Test shop' },
        setup: (window) => { google = googlePay(window); }
    });
    f.submit();
    assert.deepEqual(google.requests[0].merchantInfo, { merchantId: 'BCR2DN4T000000', merchantName: 'Test shop' });
});

test('Google Pay replaces the submit button with Google\'s button in the configured style', async (t) => {
    let google;
    const f = await fixture(t, 'pcp_google_pay', {
        extra: { buttonColor: 'black', buttonType: 'buy' },
        setup: (window, document) => {
            document.documentElement.lang = 'de-DE';
            document.querySelector('form').insertAdjacentHTML('afterend', '<div data-pcp-google-pay-button hidden></div>');
            google = googlePay(window);
        }
    });
    const container = f.document.querySelector('[data-pcp-google-pay-button]');
    assert.equal(f.instance.button.hidden, true);
    assert.equal(container.hidden, false);
    assert.equal(google.buttonOptions.buttonColor, 'black');
    assert.equal(google.buttonOptions.buttonType, 'buy');
    assert.equal(google.buttonOptions.buttonLocale, 'de');
    container.querySelector('button').click();
    assert.equal(google.requests.length, 1);
    assert.equal(f.instance.busy, true);
    google.approve();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(f.submissions, 1);
});

test('Google\'s button stays hidden when Google declines the device', async (t) => {
    const f = await fixture(t, 'pcp_google_pay', { setup: (window, document) => {
        document.querySelector('form').insertAdjacentHTML('afterend', '<div data-pcp-google-pay-button hidden></div>');
        googlePay(window, { ready: false });
    } });
    assert.equal(f.document.querySelector('[data-pcp-google-pay-button]').hidden, true);
    assert.equal(f.instance.button.hidden, false);
});

test('Google Pay stays unavailable when Google declines the device', async (t) => {
    const f = await fixture(t, 'pcp_google_pay', { setup: (window) => { googlePay(window, { ready: false }); } });
    assert.equal(f.instance.ready, false);
    assert.equal(f.instance.button.disabled, true);
    assert.equal(f.el.querySelector('[data-pcp-error]').hidden, false);
});
