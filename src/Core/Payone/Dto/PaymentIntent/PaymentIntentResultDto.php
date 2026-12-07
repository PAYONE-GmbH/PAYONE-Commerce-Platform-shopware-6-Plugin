<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentIntent;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;

final readonly class PaymentIntentResultDto
{
    /** @param list<LineItemResultDto> $lineItems */
    public function __construct(
        public MoneyDto|null $amount,
        public string|null $merchantReference,
        public string|null $paymentIntentId,
        public string|null $paymentId,
        public int|null $paymentProductId,
        public bool|null $requiresApproval,
        public string|null $redirectUrl,
        public bool|null $addressSelectionAtPayPal,
        public bool|null $javaScriptSdkFlow,
        public string|null $payPalTransactionId = null,
        public array $lineItems = [],
    ) {
    }
}
