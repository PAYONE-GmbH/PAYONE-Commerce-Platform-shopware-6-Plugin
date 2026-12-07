<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler\PayPalV2PaymentHandler;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

trait PaymentMethodFlowTests
{
    public function testInvalidCustomerInputIsLoggedAsWarning(): void
    {
        // A mistyped IBAN is normal customer behaviour, not a plugin error.
        $this->profile->setTechnicalName('pcp_debit');
        $this->profile->setExtraConfig([ 'creditorId' => 'DE98ZZZ09999999999' ]);

        $log = $this->failedDebitValidation([ 'iban' => 'DE70120300000111111113', 'accountHolder' => 'Test Customer', 'mandateAccepted' => '1' ]);

        self::assertTrue($log->hasWarningThatContains('PAYONE payment validation failed.'));
        self::assertFalse($log->hasErrorRecords());
    }

    public function testMissingConfigurationDuringValidationIsLoggedAsError(): void
    {
        // The merchant has to act: no creditor ID configured for SEPA direct debit.
        $this->profile->setTechnicalName('pcp_debit');
        $this->profile->setExtraConfig([ 'creditorId' => '' ]);

        $log = $this->failedDebitValidation([ 'iban' => 'DE85123456782599100003', 'accountHolder' => 'Test Customer', 'mandateAccepted' => '1' ]);

        self::assertTrue($log->hasErrorThatContains('PAYONE payment validation failed.'));
    }

    /** @param array<string, string> $input */
    private function failedDebitValidation(array $input): TestHandler
    {
        $context = $this->createMock(SalesChannelContext::class);
        $method  = new PaymentMethodEntity();
        $method->setId(self::METHOD);
        $context->method('getPaymentMethod')->willReturn($method);
        $context->method('getSalesChannelId')->willReturn(self::CHANNEL);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $log     = new TestHandler();
        $handler = \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::create('pcp_debit', $this->handlerServices(new Logger('pcp', [ $log ])));
        $input['csrf'] = $this->guard->token($this->request, self::CHANNEL, self::METHOD);

        try {
            $handler->validate(new Cart('test-cart'), new RequestDataBag([ 'pcpPayment' => $input ]), $context);
            self::fail('Validation must fail.');
        } catch (PaymentException) {
        }

        return $log;
    }

    public function testValidationFailureIsLoggedButNotChainedToTheCore(): void
    {
        $context = $this->createMock(SalesChannelContext::class);
        $method  = new PaymentMethodEntity();
        $method->setId(self::METHOD);
        $context->method('getPaymentMethod')->willReturn($method);
        $context->method('getSalesChannelId')->willReturn(self::CHANNEL);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $log     = new TestHandler();
        $handler = new PayPalV2PaymentHandler($this->handlerServices(new Logger('pcp', [ $log ])));

        try {
            $handler->validate(new Cart('test-cart'), new RequestDataBag([ 'pcpPayment' => [ 'csrf' => 'forged' ] ]), $context);
            self::fail('Validation must fail for a forged CSRF token.');
        } catch (PaymentException $exception) {
            // Shopware logs a chained exception unsanitized; the plugin log below already has the cause.
            self::assertNull($exception->getPrevious());
        }
        self::assertTrue($log->hasErrorThatContains('PAYONE payment validation failed.'));
        $context = $log->getRecords()[0]->context;
        self::assertSame(AccessDeniedHttpException::class, $context['exception_class']);
        self::assertSame('Invalid payment request.', $context['exception_message']);
        self::assertSame(self::METHOD, $context['payment_method_id']);
    }

    public function testPaymentFailureIsLoggedButNotChainedToTheCore(): void
    {
        $log     = new TestHandler();
        $handler = new PayPalV2PaymentHandler($this->handlerServices(new Logger('pcp', [ $log ])));

        try {
            // No CSRF token in the payload: the orchestrator rejects the request before contacting PAYONE.
            $handler->pay(
                $this->request,
                new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
                Context::createDefaultContext(),
                null,
            );
            self::fail('Payment must fail without a CSRF token.');
        } catch (PaymentException $exception) {
            // Shopware logs a chained exception unsanitized; the plugin log below already has the cause.
            self::assertNull($exception->getPrevious());
        }
        self::assertTrue($log->hasErrorThatContains('PAYONE payment failed.'));
        $context = $log->getRecords()[0]->context;
        self::assertSame('Invalid payment request.', $context['exception_message']);
        self::assertSame(self::TX, $context['order_transaction_id']);
    }

    public function testValidateDoesNotReturnPersistablePaymentCredentials(): void
    {
        $context = $this->createMock(SalesChannelContext::class);
        $method  = new PaymentMethodEntity();
        $method->setId(self::METHOD);
        $context->method('getPaymentMethod')->willReturn($method);
        $context->method('getSalesChannelId')->willReturn(self::CHANNEL);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $this->profile->setTechnicalName('pcp_card');
        $handler = \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::create('pcp_card', $this->handlerServices());
        self::assertNull(
            $handler->validate(
                new Cart('test-cart'),
                new RequestDataBag(
                    [
                        'pcpPayment' => [
                            'csrf' => $this->guard->token(
                                $this->request,
                                self::CHANNEL,
                                self::METHOD,
                            ),
                            'paymentProcessingToken' => 'transient-credential',
                            'cardScheme'             => 'visa',
                        ],
                    ],
                ),
                $context,
            ),
        );
    }
    public function testGooglePayTokenIsBase64EncodedForTheNativeSdk(): void
    {
        $this->profile->setTechnicalName('pcp_google_pay');
        $profile = $this->settings->profile(
            self::METHOD,
            self::CHANNEL,
            Context::createDefaultContext(),
        );
        $token  = '{"protocolVersion":"ECv2","signedMessage":"encrypted-test-data"}';
        $method = \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::create('pcp_google_pay')->buildPaymentMethod(new \PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext(
            $profile,
            [ 'walletToken' => $token ],
            $this->request,
            'https://shop.example/return',
            'reference',
        ));
        $sdk = (new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentMethodSdkMapper(new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper()))->map($method);
        self::assertSame(
            $token,
            base64_decode($sdk->getMobilePaymentMethodSpecificInput()->getEncryptedPaymentData(), true),
        );
        self::assertSame(320, $sdk->getMobilePaymentMethodSpecificInput()->getPaymentProductId());
    }
    public function testApplePayMapsTokenNetworkAndAlwaysUsesTheMerchantCertificate(): void
    {
        $this->profile->setTechnicalName('pcp_apple_pay');
        // Profiles saved before mass enablement was removed may still carry it.
        $this->profile->setExtraConfig([
            'integrationType' => 'MASS_ENABLEMENT',
            'domainName'      => 'shop.example',
            'displayName'     => 'Test shop',
        ]);
        $profile = $this->settings->profile(
            self::METHOD,
            self::CHANNEL,
            Context::createDefaultContext(),
        );
        $input = [
            'walletNetwork' => 'MasterCard',
            'walletToken'   => \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode(
                [
                    'data'      => base64_encode('encrypted-test-data'),
                    'signature' => base64_encode('signature-test-data'),
                    'version'   => 'EC_v1',
                    'header'    => [
                        'ephemeralPublicKey' => base64_encode('key'),
                        'publicKeyHash'      => base64_encode('hash'),
                        'transactionId'      => str_repeat('a', 64),
                    ],
                ],
            ),
        ];
        $method = \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::create('pcp_apple_pay')->buildPaymentMethod(new \PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext(
            $profile,
            $input,
            $this->request,
            'https://shop.example/return',
            'reference',
        ));
        $sdk = (new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentMethodSdkMapper(new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper()))->map($method)->getMobilePaymentMethodSpecificInput();
        self::assertSame(
            'MERCHANT_CERTIFICATE',
            $sdk->getPaymentProduct302SpecificInput()->getIntegrationType(),
        );
        self::assertSame('MASTERCARD', $sdk->getPaymentProduct302SpecificInput()->getNetwork()->value);
        self::assertNull($sdk->getPaymentProduct302SpecificInput()->getDomainName());
        self::assertSame('EC_V1', $sdk->getPaymentProduct302SpecificInput()->getToken()->getVersion());
        self::assertSame(
            'https://shop.example/return',
            $sdk->getThreeDSecure()->getRedirectionData()->getReturnUrl(),
        );
    }
}
