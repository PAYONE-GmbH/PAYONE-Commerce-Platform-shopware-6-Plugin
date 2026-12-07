<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class MoneyDto
{
    public function __construct(
        public int $amount,
        public string $currencyCode,
    ) {
    }
}
