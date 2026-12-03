<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;

final readonly class LineItemResultDto
{
    /**
     * @param list<array{status: string|null, quantity: int|null}> $statuses
     */
    public function __construct(
        public string|null $localId,
        public string|null $payoneItemId,
        public string|null $productNumber,
        public string|null $label,
        public int $unitPrice,
        public int $quantity,
        public int|null $taxAmount,
        public array $statuses,
        public ProductType|null $type = null,
    ) {
    }
}
