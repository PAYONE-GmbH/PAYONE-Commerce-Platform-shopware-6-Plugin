<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentReferenceDto;

final readonly class CreatePaymentIntentRequest
{
    /** @param list<LineItemDto> $lineItems */
    public function __construct(
        public string $merchantId,
        public PaymentReferenceDto $reference,
        public MoneyDto|null $amount = null,
        public array $lineItems = [],
        public bool|null $requiresApproval = null,
        public int|null $paymentProductId = null,
        public bool|null $addressSelectionAtPayPal = null,
        public bool|null $javaScriptSdkFlow = null,
        public string|null $returnUrl = null,
    ) {
    }
}
