<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\CancellationReason;

final readonly class CapturePaymentExecutionRequest
{
    /** @param list<LineItemDto> $deliveryItems */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentExecutionId,
        public int|null $amount = null,
        public bool $isFinal = false,
        public CancellationReason|null $cancellationReason = null,
        public PaymentReferenceDto|null $reference = null,
        public array $deliveryItems = [],
        public FundSplitDto|null $fundSplit = null,
    ) {
    }
}
