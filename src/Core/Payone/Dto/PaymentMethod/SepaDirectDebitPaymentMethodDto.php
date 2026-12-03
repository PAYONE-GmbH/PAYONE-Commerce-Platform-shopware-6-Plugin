<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\MandateRecurrenceType;

final readonly class SepaDirectDebitPaymentMethodDto implements PaymentMethodDto
{
    public function __construct(
        private int $paymentProductId,
        public string|null $existingUniqueMandateReference = null,
        public BankAccountDto|null $bankAccount = null,
        public string|null $uniqueMandateReference = null,
        public string|null $dateOfSignature = null,
        public string|null $creditorId = null,
        public MandateRecurrenceType $recurrenceType = MandateRecurrenceType::Unique,
        public CustomerDeviceDto|null $customerDevice = null,
    ) {
    }

    #[\Override]
    public function paymentProductId(): int
    {
        return $this->paymentProductId;
    }
}
