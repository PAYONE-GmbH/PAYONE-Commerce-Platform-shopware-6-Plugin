<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Serializer\ApplePayExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PHPUnit\Framework\TestCase;

final class ApplePayExtraConfigDenormalizerTest extends TestCase
{
    public function testOnlyVisaMastercardAndGirocardAreKept(): void
    {
        $config = (new ApplePayExtraConfigDenormalizer())->denormalize(
            [ 'supportedNetworks' => [ 'amex', 'visa', 'jcb', 'girocard', 'discover', 'masterCard' ] ],
            ApplePayExtraConfig::class,
        );

        self::assertSame([ 'visa', 'masterCard', 'girocard' ], $config->supportedNetworks);
    }

    public function testDefaultIsVisaMastercardAndGirocard(): void
    {
        $config = (new ApplePayExtraConfigDenormalizer())->denormalize([], ApplePayExtraConfig::class);

        self::assertSame([ 'visa', 'masterCard', 'girocard' ], $config->supportedNetworks);
    }
}
