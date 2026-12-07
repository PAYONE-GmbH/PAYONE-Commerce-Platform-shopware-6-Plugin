<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class AddressDto
{
    public function __construct(
        public string $street,
        public string $houseNumber,
        public string $zip,
        public string $city,
        public string $countryCode,
        public string|null $additionalInfo = null,
        public string|null $state = null,
        public string|null $firstName = null,
        public string|null $surname = null,
        public string|null $title = null,
    ) {
    }
}
