<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;
use PayoneCommercePlatform\Shopware6\Provider\Wero\WeroAvailability;
use PayoneCommercePlatform\Shopware6\Provider\Wero\Serializer\WeroExtraConfigDenormalizer;
use PHPUnit\Framework\TestCase;

class WeroAvailabilityTest extends TestCase
{
    public function testProfilesWithoutCountriesDefaultToTheCountriesPayoneSupports(): void
    {
        // Profiles saved before the setting existed only contain the capture trigger.
        $config = (new WeroExtraConfigDenormalizer())->denormalize([ 'captureTrigger' => 'shipping' ], WeroExtraConfig::class);

        self::assertSame([ 'DE', 'BE' ], $config->allowedCountries);
    }

    public function testWeroIsOnlyOfferedForAllowedBillingCountriesInEuro(): void
    {
        $availability = new WeroAvailability();
        $config       = new WeroExtraConfig('shipping', [ 'DE', 'BE' ]);

        self::assertTrue($availability->allows($config, 'DE', 'EUR'));
        self::assertTrue($availability->allows($config, 'be', 'EUR'));
        // PAYONE rejects other countries without a reason (seen in the sandbox for ES).
        self::assertFalse($availability->allows($config, 'ES', 'EUR'));
        self::assertFalse($availability->allows($config, 'DE', 'CHF'));
    }

    public function testWeroStaysListedWhileTheBillingCountryIsStillUnknown(): void
    {
        // Placing an order always has a customer; only lists shown before login lack the country.
        self::assertTrue((new WeroAvailability())->allows(new WeroExtraConfig('shipping', [ 'DE' ]), null, 'EUR'));
    }
}
