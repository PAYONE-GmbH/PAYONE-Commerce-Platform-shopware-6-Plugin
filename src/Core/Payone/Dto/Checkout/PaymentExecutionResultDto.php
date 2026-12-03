<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentEventDto;

final readonly class PaymentExecutionResultDto
{
    /**
     * @param list<PaymentEventDto> $events
     * @param list<FundSplitDto> $fundSplits
     */
    public function __construct(
        public string|null $paymentExecutionId,
        public string|null $paymentId,
        public string|null $merchantReference,
        public string|null $paymentChannel,
        public \DateTimeImmutable|null $createdAt,
        public \DateTimeImmutable|null $lastUpdatedAt,
        public string|null $previousPayment = null,
        public array $events = [],
        public array $fundSplits = [],
    ) {
    }
}
