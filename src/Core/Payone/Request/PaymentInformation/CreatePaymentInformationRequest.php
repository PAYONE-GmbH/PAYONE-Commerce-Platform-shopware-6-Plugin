<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\PaymentChannel;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\PaymentType;

final readonly class CreatePaymentInformationRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public MoneyDto $amount,
        public PaymentType $type,
        public PaymentChannel $paymentChannel,
        public int $paymentProductId,
        public string|null $merchantReference = null,
    ) {
    }
}
