<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class ApplePayExtraConfig implements PcpExtraConfigInterface
{
    /** Networks offered when the profile has never set any. */
    public const DEFAULT_SUPPORTED_NETWORKS = [ 'visa', 'masterCard', 'amex' ];

    /**
     * @param list<string> $supportedNetworks
     */
    public function __construct(
        public string $merchantIdentifier,
        public string $displayName,
        public string $domainName,
        public array $supportedNetworks,
        public string $domainAssociation = '',
    ) {
    }
}
