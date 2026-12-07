<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Payment\PaymentException;

final class StorefrontSnippetTest extends TestCase
{
    /**
     * The storefront shows payment errors as the snippet "error.<error code>". Shopware 6.7 ships no snippet
     * for the codes our payment handlers throw, so customers would see the raw key.
     */
    #[DataProvider('locales')]
    public function testPaymentErrorCodesThrownByTheHandlersHaveSnippets(string $locale): void
    {
        $snippets = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/src/Resources/snippet/storefront.' . $locale . '.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        foreach ([ PaymentException::PAYMENT_VALIDATE_PREPARED_ERROR, PaymentException::PAYMENT_ASYNC_PROCESS_INTERRUPTED ] as $code) {
            self::assertNotEmpty($snippets['error'][$code] ?? null, $locale . ' snippet error.' . $code . ' is missing.');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function locales(): iterable
    {
        yield 'de-DE' => [ 'de-DE' ];
        yield 'en-GB' => [ 'en-GB' ];
    }
}
