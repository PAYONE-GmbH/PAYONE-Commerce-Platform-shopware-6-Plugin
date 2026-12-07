<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutInputDto;

final readonly class CreateCheckoutRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public CheckoutInputDto $checkout,
    ) {
    }
}
