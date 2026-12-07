<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class CustomerDeviceDto
{
    public function __construct(
        public string|null $ipAddress = null,
        public string|null $deviceToken = null,
        public string|null $acceptHeader = null,
        public string|null $userAgent = null,
    ) {
    }
}
