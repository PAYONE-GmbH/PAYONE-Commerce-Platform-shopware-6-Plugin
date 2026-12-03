<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;

final readonly class UpdateCommerceCaseRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public CustomerDto $customer,
    ) {
    }
}
