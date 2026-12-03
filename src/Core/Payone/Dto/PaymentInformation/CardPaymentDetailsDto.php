<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation;

final readonly class CardPaymentDetailsDto
{
    public function __construct(
        public string|null $maskedCardNumber,
        public string|null $paymentProcessingToken,
        public string|null $reportingToken,
        public string|null $cardAuthorizationId,
    ) {
    }
}
