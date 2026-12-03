<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class PayPalV2ExtraConfig implements PcpExtraConfigInterface
{
    public function __construct(
        public bool $addressSelectionAtPayPal,
        public bool $javaScriptSdkFlow,
    ) {
    }
}
