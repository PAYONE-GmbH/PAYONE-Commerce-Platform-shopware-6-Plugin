<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;

final readonly class CreateFundSplitRequest
{
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentExecutionId,
        public string $eventId,
        public FundSplitDto $fundSplit,
    ) {
    }
}
