<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;

final readonly class OrderResultDto
{
    /** @param list<LineItemResultDto> $lineItems */
    public function __construct(
        public PaymentResultDto|null $payment,
        public array $lineItems,
    ) {
    }
}
