<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayDomainAssociation;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Serializer\ApplePayExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PHPUnit\Framework\TestCase;

class ApplePayDomainAssociationTest extends TestCase
{
    public function testTheFileIsServedAsIssued(): void
    {
        $file = "7B2270737049223A2241443631454345363042\n";

        self::assertSame($file, (new ApplePayDomainAssociation())->content($this->config($file)));
    }

    public function testProfilesWithoutAFileServeNothing(): void
    {
        // Profiles saved before the setting existed have no domainAssociation key.
        $config = (new ApplePayExtraConfigDenormalizer())->denormalize([ 'merchantIdentifier' => 'merchant.shop' ], ApplePayExtraConfig::class);

        self::assertNull((new ApplePayDomainAssociation())->content($config));
        self::assertNull((new ApplePayDomainAssociation())->content($this->config(" \n")));
    }

    public function testOnlyPlainTextUpToTheSizeLimitIsServed(): void
    {
        $association = new ApplePayDomainAssociation();

        self::assertNull($association->content($this->config("<html>\x00</html>")));
        self::assertNull($association->content($this->config("7B22\xC3\xA4")));
        self::assertNull($association->content($this->config(str_repeat('A', ApplePayDomainAssociation::MAX_LENGTH + 1))));
        self::assertNotNull($association->content($this->config(str_repeat('A', ApplePayDomainAssociation::MAX_LENGTH))));
    }

    private function config(string $file): ApplePayExtraConfig
    {
        return new ApplePayExtraConfig('merchant.shop', 'Shop', 'shop.example', [ 'visa' ], $file);
    }
}
