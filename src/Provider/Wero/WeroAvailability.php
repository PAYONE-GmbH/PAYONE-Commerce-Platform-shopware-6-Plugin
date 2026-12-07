<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero;

use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;

/**
 * PAYONE rejects Wero without a reason outside its supported countries, and Wero only supports euro.
 */
final readonly class WeroAvailability
{
    public function allows(WeroExtraConfig $config, string|null $billingCountry, string $currency): bool
    {
        if ('EUR' !== strtoupper($currency)) {
            return false;
        }

        // Before login there is no billing address yet; placing the order always has one.
        return null === $billingCountry || in_array(strtoupper($billingCountry), $config->allowedCountries, true);
    }
}
