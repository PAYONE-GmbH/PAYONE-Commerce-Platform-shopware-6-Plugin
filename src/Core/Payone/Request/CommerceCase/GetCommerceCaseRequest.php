<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase;

final readonly class GetCommerceCaseRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
    ) {
    }
}
