<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CommerceContextDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\QuantityItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\CancellationReason;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType;

final readonly class DeliverOrderDto
{
    /** @param list<QuantityItemDto> $items */
    public function __construct(
        public CommerceContextDto $context,
        public OperationType $type,
        public bool $final,
        public array $items = [],
        public CancellationReason|null $cancellationReason = null,
    ) {
    }
}
