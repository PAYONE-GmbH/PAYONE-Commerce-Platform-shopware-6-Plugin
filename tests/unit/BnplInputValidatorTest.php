<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplInputValidator;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;
use PHPUnit\Framework\TestCase;

class BnplInputValidatorTest extends TestCase
{
    public function testValidConfigurationReachesTheStorefront(): void
    {
        $options = $this->validator()->storefrontOptions(
            new BnplExtraConfig('partner_1', 'merchant-2', 'https://shop.example/agb', 'https://shop.example/datenschutz?x=1'),
        );

        self::assertSame(
            [
                'paylaPartnerId'  => 'partner_1',
                'paylaMerchantId' => 'merchant-2',
                'bnplTermsUrl'    => 'https://shop.example/agb',
                'bnplPrivacyUrl'  => 'https://shop.example/datenschutz?x=1',
            ],
            $options['extra'],
        );
    }

    public function testMalformedAdminValuesAreNotHandedToTheStorefront(): void
    {
        $options = $this->validator()->storefrontOptions(
            new BnplExtraConfig('../partner', 'merchant', "https://shop.example/\njavascript:alert(1)", 'https://shop.example/"onmouseover="x'),
        );

        // No Payla IDs means no fingerprinting script; the payment then fails with a configuration error.
        self::assertSame([], $options['extra']);
    }

    private function validator(): BnplInputValidator
    {
        return new BnplInputValidator(new PaymentInputValidator($this->createMock(\Symfony\Component\Validator\Validator\ValidatorInterface::class)));
    }
}
