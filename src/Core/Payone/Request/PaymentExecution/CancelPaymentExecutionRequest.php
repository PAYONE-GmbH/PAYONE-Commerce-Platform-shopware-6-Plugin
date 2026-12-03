<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\CancellationReason;

final readonly class CancelPaymentExecutionRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentExecutionId,
        public CancellationReason|null $cancellationReason = null,
        public int|null $amount = null,
        public FundSplitDto|null $fundSplit = null,
    ) {
    }
}
