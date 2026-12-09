<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PayPalPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler\PayPalV2PaymentHandler;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PayPalSdkSettings;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Serializer\PayPalV2ExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct\PayPalV2ExtraConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PayPalSdkFlowTest extends TestCase
{
    private const LIVE_MERCHANT = 'ABCDEFGH12345';

    public function testCreationResponseExposesThePayPalOrderId(): void
    {
        $m        = 'PayoneCommercePlatform\\Sdk\\Models\\';
        $paypal   = new ($m . 'PaymentProduct840SpecificOutput')();
        $paypal->setPayPalTransactionId('9A1234567890123');
        $redirect = new ($m . 'RedirectPaymentMethodSpecificOutput')();
        $redirect->setPaymentProduct840SpecificOutput($paypal);
        $output   = new ($m . 'PaymentOutput')();
        $output->setRedirectPaymentMethodSpecificOutput($redirect);
        $payment  = new ($m . 'PaymentResponse')($output);

        $result = (new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper())
            ->mapCreatePayment(new ($m . 'CreatePaymentResponse')(payment: $payment, paymentExecutionId: 'exec'));
        self::assertSame('9A1234567890123', $result->payPalTransactionId);
    }

    public function testDenormalizerReadsNewFieldsWithSafeDefaults(): void
    {
        $denormalizer = new PayPalV2ExtraConfigDenormalizer();
        $config       = $denormalizer->denormalize([], PayPalV2ExtraConfig::class);
        self::assertFalse($config->javaScriptSdkFlow);
        self::assertSame('', $config->payPalMerchantId);
        self::assertFalse($config->payLaterEnabled);

        $config = $denormalizer->denormalize(
            [ 'javaScriptSdkFlow' => true, 'payPalMerchantId' => ' ' . self::LIVE_MERCHANT . ' ', 'payLaterEnabled' => true ],
            PayPalV2ExtraConfig::class,
        );
        self::assertSame(self::LIVE_MERCHANT, $config->payPalMerchantId);
        self::assertTrue($config->payLaterEnabled);
    }

    public function testTestModeUsesPayonesFixedSandboxMerchant(): void
    {
        $config = new PayPalV2ExtraConfig(false, true);
        self::assertSame('3QK84QGGJE5HW', PayPalSdkSettings::merchantId($config, Environment::Test));
        self::assertTrue(PayPalSdkSettings::usesSdkFlow($config, Environment::Test));
        self::assertSame(PayPalSdkSettings::TEST_CLIENT_ID, PayPalSdkSettings::clientId(Environment::Test));
        self::assertSame(PayPalSdkSettings::LIVE_CLIENT_ID, PayPalSdkSettings::clientId(Environment::Live));
    }

    public function testLiveWithoutValidMerchantIdFallsBackToRedirect(): void
    {
        self::assertFalse(PayPalSdkSettings::usesSdkFlow(new PayPalV2ExtraConfig(false, true), Environment::Live));
        self::assertFalse(PayPalSdkSettings::usesSdkFlow(new PayPalV2ExtraConfig(false, true, 'abc&x=1'), Environment::Live));
        self::assertTrue(PayPalSdkSettings::usesSdkFlow(new PayPalV2ExtraConfig(false, true, self::LIVE_MERCHANT), Environment::Live));
        self::assertFalse(PayPalSdkSettings::usesSdkFlow(new PayPalV2ExtraConfig(false, false, self::LIVE_MERCHANT), Environment::Live));
    }

    public function testSdkUrlCarriesPayoneClientIdMerchantIntentAndPayLaterSwitch(): void
    {
        $url = PayPalSdkSettings::sdkUrl(
            new PayPalV2ExtraConfig(false, true, self::LIVE_MERCHANT),
            Environment::Live,
            'EUR',
            AuthorizationMode::PreAuthorization,
        );
        self::assertNotNull($url);
        self::assertStringStartsWith('https://www.paypal.com/sdk/js?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame(PayPalSdkSettings::LIVE_CLIENT_ID, $query['client-id']);
        self::assertSame(self::LIVE_MERCHANT, $query['merchant-id']);
        self::assertSame('EUR', $query['currency']);
        self::assertSame('authorize', $query['intent']);
        self::assertSame('paylater', $query['disable-funding']);
        self::assertArrayNotHasKey('enable-funding', $query);

        $url = (string) PayPalSdkSettings::sdkUrl(
            new PayPalV2ExtraConfig(false, true, '', true),
            Environment::Test,
            'EUR',
            AuthorizationMode::Sale,
        );
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('capture', $query['intent']);
        self::assertSame('paylater', $query['enable-funding']);
        self::assertArrayNotHasKey('disable-funding', $query);

        self::assertNull(PayPalSdkSettings::sdkUrl(new PayPalV2ExtraConfig(false, true), Environment::Test, 'eu', AuthorizationMode::Sale));
    }

    public function testHandlerPassesProfileSettingsToPayone(): void
    {
        /** @var PayPalV2PaymentHandler $handler */
        $handler = PaymentHandlerFactory::create('pcp_paypal_v2');
        $profile = PaymentHandlerFactory::profile('pcp_paypal_v2', new PayPalV2ExtraConfig(true, true, self::LIVE_MERCHANT));
        $method  = $handler->buildPaymentMethod(new PaymentMethodContext($profile, [], new Request(), 'https://shop.example/return', 'ref', Environment::Live));
        self::assertInstanceOf(PayPalPaymentMethodDto::class, $method);
        self::assertTrue($method->addressSelectionAtPayPal);
        self::assertTrue($method->javaScriptSdkFlow);
        self::assertTrue($handler->approvesInStorefront($method));

        // Live without merchant ID: redirect flow, no approval in the storefront.
        $profile = PaymentHandlerFactory::profile('pcp_paypal_v2', new PayPalV2ExtraConfig(false, true));
        $method  = $handler->buildPaymentMethod(new PaymentMethodContext($profile, [], new Request(), 'https://shop.example/return', 'ref', Environment::Live));
        self::assertInstanceOf(PayPalPaymentMethodDto::class, $method);
        self::assertFalse($method->javaScriptSdkFlow);
        self::assertFalse($handler->approvesInStorefront($method));
    }

    public function testSubmitOptionsOnlyOfferTheButtonInTheSdkFlow(): void
    {
        $handler = PaymentHandlerFactory::create('pcp_paypal_v2');
        $off     = PaymentHandlerFactory::profile('pcp_paypal_v2', new PayPalV2ExtraConfig(false, false));
        self::assertSame([], $handler->storefrontSubmitOptions($off, Environment::Test, 'EUR'));

        $on      = PaymentHandlerFactory::profile('pcp_paypal_v2', new PayPalV2ExtraConfig(false, true));
        $options = $handler->storefrontSubmitOptions($on, Environment::Test, 'EUR');
        self::assertIsString($options['sdkUrl'] ?? null);
        self::assertStringContainsString('merchant-id=3QK84QGGJE5HW', $options['sdkUrl']);
        self::assertNotNull($handler->storefrontSubmitTemplate());
    }
}
