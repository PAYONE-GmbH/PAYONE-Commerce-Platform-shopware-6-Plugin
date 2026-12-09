<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Payment\MerchantReference;
use PHPUnit\Framework\TestCase;

final class MerchantReferenceTest extends TestCase
{
    private const TX = '0123456789abcdef0123456789abcdef';

    public function testDefaultIsTheTransactionId(): void
    {
        self::assertSame('sw-' . self::TX, MerchantReference::base(self::TX, null, '10001'));
        self::assertSame(self::TX, MerchantReference::mandate('sw-' . self::TX));
        self::assertSame(self::TX . '-2', MerchantReference::mandate('sw-' . self::TX . '-2'));
        self::assertSame('0123456789abcdef0123', MerchantReference::payment('sw-' . self::TX, self::TX));
    }

    public function testOrderNumberWithPrefix(): void
    {
        self::assertSame('SHOP1-10001', MerchantReference::base(self::TX, 'SHOP1-', '10001'));
        self::assertSame('10001', MerchantReference::base(self::TX, '', '10001'));
        self::assertSame('SHOP1-10001-2', MerchantReference::attempt('SHOP1-10001', 2));
        self::assertSame('SHOP1-10001-2', MerchantReference::mandate('SHOP1-10001-2'));
        self::assertSame('SHOP1-10001-2', MerchantReference::payment('SHOP1-10001-2', self::TX));
    }

    public function testInvalidOrTooLongOrderNumberFallsBackToTheDefault(): void
    {
        self::assertSame('sw-' . self::TX, MerchantReference::base(self::TX, 'SHOP_1', '10001'));
        self::assertSame('sw-' . self::TX, MerchantReference::base(self::TX, 'A', 'ORD/10001'));
        self::assertSame('sw-' . self::TX, MerchantReference::base(self::TX, str_repeat('A', 30), '100'));
        self::assertSame('sw-' . self::TX, MerchantReference::base(self::TX, 'A-', ''));
    }

    public function testPaymentReferenceOver20CharactersUsesTheTransactionId(): void
    {
        self::assertSame('0123456789abcdef0123', MerchantReference::payment('SHOPNAME-ORDER-100001', self::TX));
    }

    public function testAttemptOf(): void
    {
        self::assertSame(1, MerchantReference::attemptOf('SHOP1-10001', 'SHOP1-10001'));
        self::assertSame(3, MerchantReference::attemptOf('SHOP1-10001-3', 'SHOP1-10001'));
        self::assertSame(0, MerchantReference::attemptOf('OLD-10001', 'SHOP1-10001'));
        self::assertSame(0, MerchantReference::attemptOf('SHOP1-10001-x', 'SHOP1-10001'));
    }
}
