<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class FundSplitDto
{
    /** @param list<FundDistributionDto> $fundDistributions */
    public function __construct(
        public array $fundDistributions = [],
        public string|null $id = null,
        public string|null $paymentEventId = null,
    ) {
    }
}
