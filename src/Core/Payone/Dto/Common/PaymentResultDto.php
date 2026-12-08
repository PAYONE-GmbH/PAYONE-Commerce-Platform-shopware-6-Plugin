<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class PaymentResultDto
{
    public function __construct(
        public string|null $paymentExecutionId,
        public string|null $paymentId,
        public string|null $status,
        public PaymentStatusDetailsDto|null $statusDetails,
        public MerchantActionDto|null $merchantAction,
        public string|null $externalReference,
        /** PayPal order ID for the PayPal JavaScript SDK flow (createOrder of the PayPal button). */
        public string|null $payPalTransactionId = null,
    ) {
    }
}
