<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class DebitExtraConfig implements PcpExtraConfigInterface
{
    public function __construct(
        public string $creditorId,
    ) {
    }
}
