<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class QuantityItemDto
{
    public function __construct(
        public string $payoneItemId,
        public int $quantity,
    ) {
    }
}
