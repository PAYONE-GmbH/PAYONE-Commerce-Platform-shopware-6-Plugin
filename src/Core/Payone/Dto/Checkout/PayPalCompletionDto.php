<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

final readonly class PayPalCompletionDto implements CompletePaymentMethodDto
{
    public function __construct(
        public bool $javaScriptSdkFlow = true,
    ) {
    }
}
