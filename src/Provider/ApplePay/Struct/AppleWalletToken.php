<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct;

final readonly class AppleWalletToken
{
    public function __construct(
        public string $data,
        public string $signature,
        public AppleWalletHeader $header,
        public string $version,
    ) {
    }
}
