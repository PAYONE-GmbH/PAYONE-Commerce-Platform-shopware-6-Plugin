<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\QuantityItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\CancellationReason;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType;

final readonly class DeliverOrderRequest
{
    /** @param list<QuantityItemDto> $items */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public OperationType $type,
        public bool $final,
        public array $items = [],
        public CancellationReason|null $cancellationReason = null,
    ) {
    }
}
