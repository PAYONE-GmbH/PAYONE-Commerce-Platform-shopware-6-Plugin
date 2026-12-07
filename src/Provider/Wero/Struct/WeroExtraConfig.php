<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero\Struct;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;

final readonly class WeroExtraConfig implements PcpExtraConfigInterface
{
    /** Billing countries PAYONE accepts Wero for. */
    public const DEFAULT_ALLOWED_COUNTRIES = [ 'DE', 'BE' ];

    /**
     * @param list<string> $allowedCountries billing country ISO codes
     */
    public function __construct(
        public string $captureTrigger,
        public array $allowedCountries = self::DEFAULT_ALLOWED_COUNTRIES,
    ) {
    }
}
