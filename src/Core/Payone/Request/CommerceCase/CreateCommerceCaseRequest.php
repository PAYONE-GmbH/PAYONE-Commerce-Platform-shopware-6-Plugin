<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutInputDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;

final readonly class CreateCommerceCaseRequest
{
    public function __construct(
        public string $merchantId,
        public string|null $merchantReference = null,
        public CustomerDto|null $customer = null,
        public CheckoutInputDto|null $checkout = null,
        public \DateTimeImmutable|null $createdAt = null,
    ) {
    }
}
