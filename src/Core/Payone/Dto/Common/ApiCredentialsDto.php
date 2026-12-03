<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;

final readonly class ApiCredentialsDto
{
    public function __construct(
        public string $apiKey,
        #[\SensitiveParameter]
        public string $apiSecret,
        public Environment $environment,
    ) {
    }
}
