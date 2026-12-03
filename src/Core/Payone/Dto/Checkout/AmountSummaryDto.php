<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

final readonly class AmountSummaryDto
{
    public function __construct(
        public int|null $open,
        public int|null $collected,
        public int|null $cancelled,
        public int|null $refunded,
        public int|null $chargeback,
    ) {
    }
}
