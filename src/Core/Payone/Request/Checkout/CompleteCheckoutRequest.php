<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CompletePaymentMethodDto;

final readonly class CompleteCheckoutRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public CompletePaymentMethodDto $paymentMethod,
    ) {
    }
}
