<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Integration\Payment\MinorUnits;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use PayoneCommercePlatform\Shopware6\Integration\Security\WebhookSignature;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\AppleMerchantValidator;
use PayoneCommercePlatform\Shopware6\Provider\Card\Serializer\CardExtraConfigDenormalizer;
use PayoneCommercePlatform\Shopware6\Provider\Card\Struct\CardExtraConfig;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\DebitExtraConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class PaymentSecurityTest extends TestCase
{
    public function testSignatureAuthenticatesExactRawBody(): void
    {
        $body      = '{"id":"abc", "amount":100}';
        $secret    = 'primary-api-secret';
        $signature = base64_encode(
            hash_hmac(
                'sha256',
                $body,
                $secret,
                true,
            ),
        );
        $verifier = new WebhookSignature();
        self::assertTrue(
            $verifier->verify(
                $body,
                $signature,
                $secret,
            ),
        );
        self::assertFalse(
            $verifier->verify(
                str_replace(
                    '100',
                    '101',
                    $body,
                ),
                $signature,
                $secret,
            ),
        );
        self::assertFalse(
            $verifier->verify(
                str_replace(
                    ' ',
                    '',
                    $body,
                ),
                $signature,
                $secret,
            ),
        );
        self::assertFalse(
            $verifier->verify(
                $body,
                $signature,
                'another-secret',
            ),
        );
        self::assertFalse(
            $verifier->verify(
                $body,
                '*invalid*',
                $secret,
            ),
        );
        self::assertFalse(
            $verifier->verify(
                $body,
                base64_encode('short'),
                $secret,
            ),
        );
        self::assertFalse(
            $verifier->verify(
                $body,
                $signature,
                '',
            ),
        );
    }

    public function testLogsRedactNestedPaymentCredentialsAndPersonalData(): void
    {
        $sanitizer = new SensitiveDataSanitizer();
        $value     = $sanitizer->sanitize(
            [
                'operation' => 'refund',
                'apiKey'    => 'sensitive-key',
                'nested'    => [
                    'walletToken'    => 'secret-wallet',
                    'account_holder' => 'Max',
                    'iban'           => 'DE89370400440532013000',
                    'cardNumber'     => '4111111111111111',
                ],
                'exception' => new \RuntimeException('secret in message'),
                'returnUrl' => 'https://shop.example/return?token=secret',
                'checkout'  => [ 'returnUrl' => 'https://shop.example/pcp/return/0123456789abcdef0123456789abcdef' ],
                'errors'    => [ [ 'message' => 'Invalid email max.mustermann@example.com in request' ] ],
                'shipping'  => [ 'address' => [ 'additionalInfo' => 'c/o Erika Musterfrau' ] ],
                'card'      => [ 'paymentAccountReference' => 'V0010013019012345678901234567' ],
                'paypal'    => [ 'customerAccount' => [ 'payerId' => 'PAYERID12345' ] ],
                'note'      => 'DE89370400440532013000 4111111111111111',
            ],
        );
        $json = \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode($value);

        foreach ([
            'sensitive-key',
            'secret-wallet',
            'Max',
            'DE89370400440532013000',
            '4111111111111111',
            'secret in message',
            '?token=secret',
            '0123456789abcdef0123456789abcdef',
            'max.mustermann@example.com',
            'Erika Musterfrau',
            'V0010013019012345678901234567',
            'PAYERID12345',
        ] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
        self::assertSame('refund', $value['operation']);
    }

    public function testLogsKeepTechnicalFieldsThatOnlyLookSensitive(): void
    {
        $value = (new SensitiveDataSanitizer())->sanitizeArray(
            [
                'mobilePaymentMethodSpecificInput' => [
                    'authorizationMode'    => 'PRE_AUTHORIZATION',
                    'encryptedPaymentData' => 'wallet-payload',
                ],
                'lineItems'                        => [ [ 'label' => 'Product set', 'quantity' => 1 ] ],
                'invoiceData'                      => [ 'description' => 'Product set' ],
                'mandate'                          => [ 'dateOfSignature' => '20261021' ],
                'headers'                          => [ 'Authorization' => 'Bearer secret' ],
                'customer'                         => [ 'name' => 'Max Mustermann', 'companyName' => 'Mustermann GmbH' ],
                'returnReason'                     => 'MD06 Rückgabe auf Verlangen des Zahlers',
                'deviceToken'                      => 'fingerprint',
            ],
        );

        self::assertSame('PRE_AUTHORIZATION', $value['mobilePaymentMethodSpecificInput']['authorizationMode']);
        self::assertSame('Product set', $value['lineItems'][0]['label']);
        self::assertSame('Product set', $value['invoiceData']['description']);
        self::assertSame('20261021', $value['mandate']['dateOfSignature']);
        // PAYONE: the (SEPA) return reason may be visible, it helps the merchant to clarify a return.
        self::assertSame('MD06 Rückgabe auf Verlangen des Zahlers', $value['returnReason']);

        foreach ([
            $value['mobilePaymentMethodSpecificInput']['encryptedPaymentData'],
            $value['headers']['Authorization'],
            $value['customer']['name'],
            $value['customer']['companyName'],
            $value['deviceToken'],
        ] as $redacted) {
            self::assertSame('[redacted]', $redacted);
        }
    }

    #[DataProvider('appleUrls')]
    public function testAppleUrlPreventsSsrf(string $url, bool $allowed): void
    {
        self::assertSame($allowed, AppleMerchantValidator::allowedUrl($url));
    }

    public static function appleUrls(): iterable
    {
        yield [ 'https://apple-pay-gateway.apple.com/paymentservices/startSession', true ];
        yield [ 'https://cn-apple-pay-gateway.apple.com/paymentservices/startSession', true ];
        yield [ 'https://cn-apple-pay-gateway-cert.apple.com/paymentservices/startSession', true ];
        yield [ 'https://cn-apple-pay-gateway.apple.com.evil.example/paymentservices/startSession', false ];
        yield [
            'https://apple-pay-gateway-cert.apple.com:443/paymentservices/startSession',
            true,
        ];

        foreach ([
            'http://apple-pay-gateway.apple.com/paymentservices/startSession',
            'https://apple-pay-gateway.apple.com.evil.example/paymentservices/startSession',
            'https://127.0.0.1/paymentservices/startSession',
            'https://user@apple-pay-gateway.apple.com/paymentservices/startSession',
            'https://apple-pay-gateway.apple.com:444/paymentservices/startSession',
            'https://apple-pay-gateway.apple.com/paymentservices/startSession?target=internal',
            'https://apple-pay-gateway.apple.com/paymentservices/startSession#fragment',
            'https://apple-pay-gateway.apple.com/../../private',
            'https://apple-pay-gateway.apple.com:0443/paymentservices/startSession',
        ] as $url) {
            yield [ $url, false ];
        }
    }

    public function testCsrfIsBoundToSessionChannelAndMethod(): void
    {
        $request = Request::create('https://shop.example/checkout', 'POST');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $guard = new StorefrontGuard();
        $token = $guard->token(
            $request,
            'channel',
            'method',
        );
        $guard->verify(
            $request,
            'channel',
            'method',
            $token,
        );
        self::assertSame(
            $token,
            $guard->token(
                $request,
                'channel',
                'method',
            ),
        );
        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);
        $guard->verify(
            $request,
            'other-channel',
            'method',
            $token,
        );
    }

    public function testOnlySameOriginFetchesPass(): void
    {
        $guard   = new StorefrontGuard();
        $request = static function (string|null $site): Request {
            $request = Request::create('https://shop.example/checkout', 'POST');
            $request->setSession(new Session(new MockArraySessionStorage()));

            if (null !== $site) {
                $request->headers->set('sec-fetch-site', $site);
            }

            return $request;
        };

        foreach ([ 'same-origin' => true, 'same-site' => false, 'cross-site' => false, 'none' => false, '' => true ] as $site => $allowed) {
            $current = $request('' === $site ? null : $site);
            $token   = $guard->token($current, 'channel', 'method');

            try {
                $guard->verify($current, 'channel', 'method', $token);
                self::assertTrue($allowed, sprintf('Sec-Fetch-Site "%s" must be rejected.', $site));
            } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
                self::assertFalse($allowed, sprintf('Sec-Fetch-Site "%s" must pass.', $site));
            }
        }
    }

    public function testCrossSiteOriginIsRejectedEvenWithCorrectToken(): void
    {
        $request = Request::create('https://shop.example/checkout', 'POST');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->headers->set('origin', 'https://evil.example');
        $guard = new StorefrontGuard();
        $token = $guard->token(
            $request,
            'channel',
            'method',
        );
        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);
        $guard->verify(
            $request,
            'channel',
            'method',
            $token,
        );
    }

    #[DataProvider('amounts')]
    public function testExactMinorUnits(float $input, int $expected): void
    {
        self::assertSame($expected, MinorUnits::fromFloat($input));
    }

    public static function amounts(): iterable
    {
        yield [ 19.99, 1999 ];
        yield [ 0.29, 29 ];
        yield [ 0.005, 1 ];
        yield [ -1.25, -125 ];
        yield [ 9999999999.99, 999999999999 ];
    }

    public function testNonFiniteAmountIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MinorUnits::fromFloat(INF);
    }

    public function testIbanChecksumAndLengthAreValidated(): void
    {
        $builder = new PaymentInputValidator(\Symfony\Component\Validator\Validation::createValidator());
        self::assertTrue($builder->validIban('DE89 3704 0044 0532 0130 00'));
        self::assertFalse($builder->validIban('DE88 3704 0044 0532 0130 00'));
        self::assertFalse($builder->validIban('DE893704004405320130000'));
        self::assertFalse($builder->validIban('javascript:alert(1)'));
    }

    public function testMissingCreditorIdIsRejectedBeforeOrderCreation(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PaymentHandlerFactory::create('pcp_debit')->validateInput(
            [
                'iban'            => 'DE89370400440532013000',
                'accountHolder'   => 'Customer',
                'mandateAccepted' => '1',
            ],
            PaymentHandlerFactory::profile('pcp_debit', new DebitExtraConfig('')),
        );
    }

    public function testSepaValidationIncludesTheNewerEpcCountries(): void
    {
        $builder = new PaymentInputValidator(\Symfony\Component\Validator\Validation::createValidator());
        self::assertTrue($builder->validIban('AL47212110090000000235698741'));
        self::assertTrue($builder->validIban('ME25505000012345678951'));
        self::assertTrue($builder->validIban('MD24AG000225100013104168'));
        self::assertFalse($builder->validIban('SA0380000000608010167519'));
    }

    public function testCardProductCannotBeChangedToAnotherPaymentMethod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PaymentHandlerFactory::create('pcp_card')->validateInput(
            [ 'paymentProcessingToken' => 'transient', 'cardScheme' => 'paypal' ],
            PaymentHandlerFactory::profile(
                'pcp_card',
                (new CardExtraConfigDenormalizer())->denormalize([], CardExtraConfig::class),
            ),
        );
    }

    public function testOnlyTheSecuredPaymentMethodsCanBePaused(): void
    {
        $pausable = [];

        foreach (PaymentHandlerFactory::registry() as $method) {
            if ($method->isPausable()) {
                $pausable[] = $method::getTechnicalName();
            }
        }

        self::assertEqualsCanonicalizing([ 'pcp_secured_direct_debit', 'pcp_secured_invoice' ], $pausable);
    }

    public function testPartialRefundAndPauseHaveCorrectFinancialStates(): void
    {
        self::assertSame(
            'refunded_partially',
            CheckoutSnapshot::state(
                [
                    'status'  => 'REFUNDED',
                    'amounts' => [
                        'open'      => 0,
                        'collected' => 800,
                        'refunded'  => 200,
                    ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'refunded_partially',
            CheckoutSnapshot::state(
                [
                    'status'  => 'REFUNDED',
                    'amounts' => [
                        'open'      => 0,
                        'collected' => 300,
                        'refunded'  => 700,
                    ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'refunded',
            CheckoutSnapshot::state(
                [
                    'amounts' => [
                        'open'      => 0,
                        'collected' => 0,
                        'refunded'  => 1000,
                    ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'refunded_partially',
            CheckoutSnapshot::state(
                [
                    'amounts' => [
                        'open'      => 500,
                        'collected' => 0,
                        'refunded'  => 500,
                    ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'pending',
            CheckoutSnapshot::state(
                [
                    'paymentStatus' => 'PAYMENT_COMPLETED',
                    'amounts'       => [ 'collected' => 0, 'refunded' => 0 ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'authorized',
            CheckoutSnapshot::state(
                [
                    'status'        => 'PENDING_CAPTURE',
                    'paymentStatus' => 'PAYMENT_COMPLETED',
                    'amounts'       => [ 'collected' => 1000 ],
                ],
                1000,
            ),
        );
        self::assertSame(
            'paid',
            CheckoutSnapshot::state([ 'status' => 'PAUSED', 'amounts' => [ 'collected' => 1000 ] ], 1000),
        );
        self::assertSame(
            'chargeback',
            CheckoutSnapshot::state([ 'status' => 'CAPTURED', 'amounts' => [ 'chargeback' => 1000 ] ], 1000),
        );
    }
}
