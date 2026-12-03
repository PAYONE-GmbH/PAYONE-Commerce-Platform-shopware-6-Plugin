<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

/**
 * Settings of the secured (BNPL) payment methods: the Payla device fingerprinting ids and the legal texts the
 * customer has to accept.
 */
final readonly class BnplExtraConfig implements PcpExtraConfigInterface
{
    public function __construct(
        public string $paylaPartnerId,
        public string $paylaMerchantId,
        public string $bnplTermsUrl,
        public string $bnplPrivacyUrl,
    ) {
    }
}
