<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

final class StorefrontTemplateTest extends TestCase
{
    public function testPaymentFieldsBelongToCheckoutFormAndPublicJsonIsEscaped(): void
    {
        $twig = self::twig();

        foreach ([ 'trans', 'sw_sanitize' ] as $filter) {
            $twig->addFilter(new TwigFilter($filter, static fn (string $value): string => $value));
        }
        $options = [
            'method' => 'pcp_secured_direct_debit',
            'csrf'   => 'nonce',
            'email'  => '"><script>alert(1)</script>',
            'extra'  => [
                'creditorId'   => 'DE98ZZZ09999999999',
                'bnplTermsUrl' => 'https://example.invalid/terms',
            ],
        ];
        $handler = PaymentHandlerFactory::create('pcp_secured_direct_debit');
        $html    = $twig->render(
            'storefront/component/payment/pcp-input.html.twig',
            [
                'page' => [
                    'extensions' => [
                        'pcp' => new ArrayStruct($options + [
                            'serialized'    => JsonSerializerFactory::create()->encode($options),
                            'formTemplates' => $handler->storefrontFormTemplates(),
                        ]),
                    ],
                ],
            ],
        );
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        self::assertSame(0, $xpath->query('//script')->length);
        self::assertSame(6, $xpath->query('//input[@form="confirmOrderForm"]')->length);
        self::assertSame(5, $xpath->query('//input[@required]')->length);
        $element = $xpath->query('//*[@data-pcp-payment]')->item(0);
        self::assertSame(
            $options,
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->decodeArray($element->getAttribute('data-pcp-payment-options')),
        );
    }

    public function testApplePayButtonIsOnlyRenderedForAnAvailableApplePay(): void
    {
        $twig   = self::twig();
        $render = static fn (array $pcp): string => $twig->render(
            'storefront/component/payment/pcp-submit.html.twig',
            [ 'page' => [ 'extensions' => [ 'pcp' => new ArrayStruct($pcp) ] ], 'app' => [ 'request' => [ 'locale' => 'de-DE' ] ] ],
        );
        $apple = [ 'submitTemplate' => PaymentHandlerFactory::create('pcp_apple_pay')->storefrontSubmitTemplate() ];

        $html = $render($apple);
        self::assertStringContainsString('src="https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js"', $html);
        self::assertMatchesRegularExpression('/<apple-pay-button[^>]*data-pcp-apple-pay-button[^>]*locale="de-DE"[^>]*hidden/s', $html);

        self::assertSame('', trim($render($apple + [ 'unavailable' => true ])));
    }

    public function testGooglePayButtonIsOnlyRenderedForAnAvailableGooglePay(): void
    {
        $twig   = self::twig();
        $render = static fn (array $pcp): string => $twig->render(
            'storefront/component/payment/pcp-submit.html.twig',
            [ 'page' => [ 'extensions' => [ 'pcp' => new ArrayStruct($pcp) ] ] ],
        );
        $google = [ 'submitTemplate' => PaymentHandlerFactory::create('pcp_google_pay')->storefrontSubmitTemplate() ];

        $html = $render($google);
        self::assertMatchesRegularExpression('/<div[^>]*data-pcp-google-pay-button[^>]*hidden/s', $html);
        self::assertStringNotContainsString('<script', $html);

        self::assertSame('', trim($render($google + [ 'unavailable' => true ])));
    }

    public function testPayPalButtonReplacesTheSubmitButtonOnlyInTheSdkFlow(): void
    {
        $twig = self::twig();
        $twig->addFilter(new TwigFilter('trans', static fn (string $value): string => $value));
        $twig->addFunction(new \Twig\TwigFunction('path', static fn (string $route): string => '/account/order'));
        $twig->addFunction(new \Twig\TwigFunction('asset', static fn (string $path): string => '/' . $path));
        $render = static fn (array $pcp): string => $twig->render(
            'storefront/component/payment/pcp-submit.html.twig',
            [ 'page' => [ 'extensions' => [ 'pcp' => new ArrayStruct($pcp) ] ] ],
        );
        $handler = PaymentHandlerFactory::create('pcp_paypal_v2');
        $paypal  = [ 'submitTemplate' => $handler->storefrontSubmitTemplate() ];
        $options = '{"sdkUrl":"https:\/\/www.paypal.com\/sdk\/js?client-id=x\u0026a=\"b"}';

        $html     = $render($paypal + [ 'submitOptions' => $options ]);
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath   = new \DOMXPath($document);
        $element = $xpath->query('//*[@data-pcp-paypal-checkout]')->item(0);
        self::assertNotNull($element);
        self::assertSame($options, $element->getAttribute('data-pcp-paypal-options'));
        self::assertSame(1, $xpath->query('//script[@src="/bundles/payonecommerceplatform/storefront/pcp-paypal-button.js"]')->length);
        // No inline script: the options travel in an escaped attribute.
        self::assertSame(0, $xpath->query('//script[not(@src)]')->length);

        self::assertSame('', trim($render($paypal + [ 'submitOptions' => '[]' ])));
        self::assertSame('', trim($render($paypal + [ 'submitOptions' => $options, 'unavailable' => true ])));
    }

    public function testCardFormOpensTheConnectionsToTheTokenizerOfItsEnvironment(): void
    {
        $twig      = self::twig();
        $templates = PaymentHandlerFactory::create('pcp_card')->storefrontFormTemplates();
        $render    = static fn (string $mode): string => $twig->render($templates[0], [ 'pcp' => [ 'mode' => $mode ] ]);

        self::assertStringContainsString('href="https://sdk.preprod.tokenization.secure.payone.com" crossorigin', $render('test'));
        self::assertStringContainsString('href="https://iframe.tokenization.secure.payone.com"', $render('live'));
        self::assertStringNotContainsString('preprod', $render('live'));
    }

    /**
     * Shopware's sw_include works like include here; the plugin's templates are addressed by its Twig namespace.
     */
    private static function twig(): Environment
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/src/Resources/views');
        $loader->addPath(dirname(__DIR__, 2) . '/src/Resources/views', 'PayoneCommercePlatform');
        $twig = new Environment($loader);
        $twig->addTokenParser(new class() extends \Twig\TokenParser\IncludeTokenParser {
            public function getTag(): string
            {
                return 'sw_include';
            }
        });

        return $twig;
    }
}
