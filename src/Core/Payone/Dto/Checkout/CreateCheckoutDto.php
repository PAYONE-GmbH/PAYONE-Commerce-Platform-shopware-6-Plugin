<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

final readonly class CreateCheckoutDto
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public CheckoutInputDto $checkout,
    ) {
    }
}
