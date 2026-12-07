<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase;

final readonly class CommerceCaseCollectionDto
{
    /** @param list<CommerceCaseResultDto> $items */
    public function __construct(
        public array $items,
    ) {
    }
}
