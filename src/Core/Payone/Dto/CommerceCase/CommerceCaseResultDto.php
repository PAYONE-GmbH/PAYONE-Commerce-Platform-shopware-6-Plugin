<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;

final readonly class CommerceCaseResultDto
{
    /** @param list<CheckoutResultDto> $checkouts */
    public function __construct(
        public string|null $commerceCaseId,
        public string|null $merchantReference,
        public CustomerDto|null $customer,
        public array $checkouts,
        public \DateTimeImmutable|null $createdAt,
    ) {
    }
}
