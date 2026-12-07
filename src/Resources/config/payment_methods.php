<?php

declare(strict_types=1);

use PayoneCommercePlatform\Shopware6\Provider;

return [
    Provider\ApplePay\PaymentMethod\ApplePayPaymentMethod::class,
    Provider\Card\PaymentMethod\CardPaymentMethod::class,
    Provider\GooglePay\PaymentMethod\GooglePayPaymentMethod::class,
    Provider\PayPal\PaymentMethod\PayPalV2PaymentMethod::class,
    Provider\Payone\PaymentMethod\PayoneDebitPaymentMethod::class,
    Provider\Payone\PaymentMethod\PayoneSecuredDirectDebitPaymentMethod::class,
    Provider\Payone\PaymentMethod\PayoneSecuredInvoicePaymentMethod::class,
    Provider\Wero\PaymentMethod\WeroPaymentMethod::class,
];
