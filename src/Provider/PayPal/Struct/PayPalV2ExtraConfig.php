<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class PayPalV2ExtraConfig implements PcpExtraConfigInterface
{
    public function __construct(
        public bool $addressSelectionAtPayPal,
        public bool $javaScriptSdkFlow,
        /** The merchant's own PayPal merchant ID, only needed for the JavaScript SDK flow in live mode. */
        public string $payPalMerchantId = '',
        /** Shows PayPal's "Pay Later" button next to the PayPal button in the JavaScript SDK flow. */
        public bool $payLaterEnabled = false,
    ) {
    }
}
