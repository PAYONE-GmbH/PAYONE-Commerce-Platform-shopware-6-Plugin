<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;

final readonly class FinancingPaymentMethodDto implements PaymentMethodDto
{
    public function __construct(
        private int $paymentProductId,
        public bool $requiresApproval = true,
        public BankAccountDto|null $bankAccount = null,
        public CustomerDeviceDto|null $customerDevice = null,
    ) {
    }

    #[\Override]
    public function paymentProductId(): int
    {
        return $this->paymentProductId;
    }
}
