<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentStatusDetailsDto;

final readonly class CancellationResultDto
{
    /** @param list<LineItemResultDto> $lineItems */
    public function __construct(
        public string|null $paymentId,
        public string|null $paymentStatus,
        public PaymentStatusDetailsDto|null $statusDetails,
        public array $lineItems,
    ) {
    }
}
