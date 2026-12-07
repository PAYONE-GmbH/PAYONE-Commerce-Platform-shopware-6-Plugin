<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\AppleMerchantValidator;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayBrowserSupport;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateStore;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem as LocalFilesystem;
use Symfony\Component\HttpClient\MockHttpClient;

class ApplePayAvailabilityTest extends TestCase
{
    private const PROFILE = '0123456789abcdef0123456789abcdef';

    private ApplePayCertificateStore $certificates;

    protected function setUp(): void
    {
        $this->certificates  = new ApplePayCertificateStore(new Filesystem(new InMemoryFilesystemAdapter()), new LocalFilesystem(), 'test-app-secret');
        [ $certificate, $key ] = ApplePayCertificateFactory::pair();
        $this->certificates->saveCertificate(self::PROFILE, $certificate);
        $this->certificates->savePrivateKey(self::PROFILE, $key, '');
    }

    /** @return iterable<string, array{string|null, bool}> */
    public static function userAgents(): iterable
    {
        yield 'Safari on macOS' => [ 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_6) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Safari/605.1.15', true ];
        yield 'Safari on iPhone' => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1', true ];
        yield 'Chrome on Linux' => [ 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', true ];
        yield 'Chrome on Android' => [ 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Mobile Safari/537.36', true ];
        yield 'Firefox on Windows' => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:131.0) Gecko/20100101 Firefox/131.0', true ];
        yield 'Firefox on Android' => [ 'Mozilla/5.0 (Android 14; Mobile; rv:131.0) Gecko/131.0 Firefox/131.0', true ];
        // ua-parser reports these as "Chrome Mobile iOS" and "Firefox iOS", which the PayonePayment plugin leaves out.
        yield 'Chrome on iPhone' => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/129.0.6668.69 Mobile/15E148 Safari/604.1', false ];
        yield 'Firefox on iPhone' => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/131.0 Mobile/15E148 Safari/605.1.15', false ];
        yield 'in-app browser on iPhone' => [ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/480.0.0.0]', false ];
        yield 'Android web view' => [ 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/129.0.6668.81 Mobile Safari/537.36', false ];
        yield 'Googlebot smartphone' => [ 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.6613.137 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', false ];
        yield 'Edge' => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36 Edg/141.0.0.0', false ];
        yield 'Opera' => [ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36 OPR/115.0.0.0', false ];
        yield 'Samsung Internet' => [ 'Mozilla/5.0 (Linux; Android 14; SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36', false ];
        yield 'no user agent' => [ null, false ];
    }

    #[DataProvider('userAgents')]
    public function testApplePayIsOnlyOfferedInTheBrowsersOfThePayonePaymentPlugin(string|null $userAgent, bool $supported): void
    {
        self::assertSame($supported, (new ApplePayBrowserSupport())->supports($userAgent));
    }

    public function testMerchantCertificateSetupCountsAsConfigured(): void
    {
        self::assertTrue($this->validator()->isConfigured($this->config(), self::PROFILE));
    }

    public function testIncompleteOrUnusableSetupsAreNotConfigured(): void
    {
        $validator = $this->validator();

        self::assertFalse($validator->isConfigured($this->config(merchantIdentifier: ''), self::PROFILE));
        self::assertFalse($validator->isConfigured($this->config(displayName: ''), self::PROFILE));
        self::assertFalse($validator->isConfigured($this->config(domainName: 'not a domain'), self::PROFILE));

        $this->certificates->delete(self::PROFILE, 'privateKey');
        self::assertFalse($validator->isConfigured($this->config(), self::PROFILE));
    }

    public function testStoreApiCannotSelectApplePayWithoutMerchantCertificate(): void
    {
        $system = $this->createMock(\Shopware\Core\System\SystemConfig\SystemConfigService::class);
        $system->method('get')->willReturn([]);
        $profiles = new PaymentProfileResolver(
            // No Apple Pay profile, neither for the sales channel nor global.
            new \Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository(
                array_fill(0, 4, []),
                new \PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition(),
            ),
            new \PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory($system, new \Symfony\Component\HttpFoundation\RequestStack()),
            new \PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry(),
            PaymentHandlerFactory::denormalizers(),
        );
        $subscriber = new \PayoneCommercePlatform\Shopware6\Provider\ApplePay\Subscriber\ApplePayAvailabilitySubscriber(
            $profiles,
            $this->validator(),
            new ApplePayBrowserSupport(),
        );
        $commands = new \Shopware\Core\Checkout\Gateway\Command\CheckoutGatewayCommandCollection();

        $subscriber->filterGateway(new \Shopware\Core\Checkout\Gateway\Command\Event\CheckoutGatewayCommandsCollectedEvent(
            new \Shopware\Core\Checkout\Gateway\Command\Struct\CheckoutGatewayPayloadStruct(
                new \Shopware\Core\Checkout\Cart\Cart('test'),
                \Shopware\Core\Test\Generator::generateSalesChannelContext(),
                new \Shopware\Core\Checkout\Payment\PaymentMethodCollection(),
                new \Shopware\Core\Checkout\Shipping\ShippingMethodCollection(),
            ),
            $commands,
        ));

        $removed = $commands->first();
        self::assertInstanceOf(\Shopware\Core\Checkout\Gateway\Command\RemovePaymentMethodCommand::class, $removed);
        self::assertSame('pcp_apple_pay', $removed->paymentMethodTechnicalName);
    }

    private function validator(): AppleMerchantValidator
    {
        // isConfigured() only reads the given profile config and the certificate store.
        $profiles = (new \ReflectionClass(PaymentProfileResolver::class))->newInstanceWithoutConstructor();

        return new AppleMerchantValidator($profiles, $this->certificates, new MockHttpClient(), JsonSerializerFactory::create());
    }

    private function config(
        string $merchantIdentifier = 'merchant.de.example.shop',
        string $displayName = 'Example Shop',
        string $domainName = 'shop.example.de',
    ): ApplePayExtraConfig {
        return new ApplePayExtraConfig(
            $merchantIdentifier,
            $displayName,
            $domainName,
            [ 'visa', 'masterCard' ],
        );
    }
}
