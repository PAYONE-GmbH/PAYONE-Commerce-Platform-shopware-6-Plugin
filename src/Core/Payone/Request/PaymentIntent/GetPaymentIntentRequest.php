<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent;

final readonly class GetPaymentIntentRequest
{
    public function __construct(
        public string $merchantId,
        public string $paymentIntentId,
    ) {
    }
}
