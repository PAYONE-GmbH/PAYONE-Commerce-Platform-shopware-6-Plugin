<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\FundDistributionType;

final readonly class FundDistributionDto
{
    public function __construct(
        public string $accountId,
        public int $amount,
        public FundDistributionType $type,
        public string|null $id = null,
        public string|null $description = null,
        public string|null $merchantReference = null,
        public string|null $merchantParameters = null,
    ) {
    }
}
