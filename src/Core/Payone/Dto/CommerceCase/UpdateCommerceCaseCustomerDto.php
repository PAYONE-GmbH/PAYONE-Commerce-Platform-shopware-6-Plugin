<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;

final readonly class UpdateCommerceCaseCustomerDto
{
    public function __construct(
        public CommerceCaseReferenceDto $reference,
        public CustomerDto $customer,
    ) {
    }
}
