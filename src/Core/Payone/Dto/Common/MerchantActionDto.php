<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class MerchantActionDto
{
    public function __construct(
        public string|null $type,
        public string|null $redirectUrl,
    ) {
    }
}
