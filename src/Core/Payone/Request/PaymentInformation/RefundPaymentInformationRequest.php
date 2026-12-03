<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentReferenceDto;

final readonly class RefundPaymentInformationRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentInformationId,
        public MoneyDto $amount,
        public PaymentReferenceDto|null $reference = null,
        public string|null $accountHolder = null,
    ) {
    }
}
