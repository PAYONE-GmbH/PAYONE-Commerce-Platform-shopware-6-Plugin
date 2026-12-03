<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\GooglePay\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class GooglePayExtraConfig implements PcpExtraConfigInterface
{
    public function __construct(
        public string $merchantId,
        public string $merchantName,
        public string $buttonColor,
        public string $buttonType,
    ) {
    }
}
