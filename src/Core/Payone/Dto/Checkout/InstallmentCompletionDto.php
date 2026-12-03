<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\BankAccountDto;

final readonly class InstallmentCompletionDto implements CompletePaymentMethodDto
{
    public function __construct(
        public string $installmentOptionId,
        public BankAccountDto $bankAccount,
    ) {
    }
}
