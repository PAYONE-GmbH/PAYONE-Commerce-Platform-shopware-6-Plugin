<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

final readonly class ApplePayTokenDto
{
    public function __construct(
        public string $version,
        public string $signature,
        public string $transactionId,
        public string|null $applicationData = null,
        public string $integrationType = 'MERCHANT_CERTIFICATE',
        public string|null $network = null,
        public string|null $domainName = null,
        public string|null $displayName = null,
    ) {
    }
}
