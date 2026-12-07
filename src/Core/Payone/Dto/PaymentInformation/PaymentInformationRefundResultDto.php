<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;

final readonly class PaymentInformationRefundResultDto
{
    public function __construct(
        public string|null $paymentExecutionId,
        public string|null $paymentId,
        public MoneyDto|null $amount,
        public string|null $merchantReference,
        public string|null $paymentMethod,
        public string|null $status,
        public string|null $statusCategory,
    ) {
    }
}
