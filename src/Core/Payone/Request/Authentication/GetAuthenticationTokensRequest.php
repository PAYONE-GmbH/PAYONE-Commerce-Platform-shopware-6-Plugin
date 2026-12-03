<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\Authentication;

final readonly class GetAuthenticationTokensRequest
{
    public function __construct(
        public string $merchantId,
        public string|null $requestId = null,
    ) {
    }
}
