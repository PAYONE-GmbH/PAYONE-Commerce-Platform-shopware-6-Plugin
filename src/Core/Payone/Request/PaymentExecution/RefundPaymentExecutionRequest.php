<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\RefundPaymentReferenceDto;

final readonly class RefundPaymentExecutionRequest
{
    /** @param list<LineItemDto> $returnItems */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentExecutionId,
        public MoneyDto|null $amount = null,
        public RefundPaymentReferenceDto|null $reference = null,
        public string|null $returnReason = null,
        public array $returnItems = [],
        public FundSplitDto|null $fundSplit = null,
    ) {
    }
}
