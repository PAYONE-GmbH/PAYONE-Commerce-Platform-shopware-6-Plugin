<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

final readonly class CompleteCheckoutDto
{
    public function __construct(
        public CheckoutReferenceDto $reference,
        public CompletePaymentMethodDto $paymentMethod,
    ) {
    }
}
