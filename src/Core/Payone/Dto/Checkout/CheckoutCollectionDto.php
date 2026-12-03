<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

final readonly class CheckoutCollectionDto
{
    /** @param list<CheckoutResultDto> $items */
    public function __construct(
        public int $total,
        public array $items,
    ) {
    }
}
