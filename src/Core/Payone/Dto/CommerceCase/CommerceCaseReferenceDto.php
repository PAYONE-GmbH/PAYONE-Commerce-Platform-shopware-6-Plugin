<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase;

final readonly class CommerceCaseReferenceDto
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
    ) {
    }
}
