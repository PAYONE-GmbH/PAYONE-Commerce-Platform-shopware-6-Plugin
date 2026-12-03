<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;

final readonly class FundSplitResultDto
{
    public function __construct(
        public string|null $fundSplitId,
        public string|null $paymentExecutionId,
        public string|null $eventId,
        public FundSplitDto|null $fundSplit,
    ) {
    }
}
