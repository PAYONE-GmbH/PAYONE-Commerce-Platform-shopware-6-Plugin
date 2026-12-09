<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use PayoneCommercePlatform\Shopware6\Controller\PaymentReturnController;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneCommunicationException;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Migration\Migration1785159649InitialRelease;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

trait PaymentCreationFlowTests
{
    public function testMigrationsCanRunTwiceAndGlobalProfilesAreUnique(): void
    {
        (new Migration1785159649InitialRelease())->update($this->db);
        $values = [
            'id'                => Uuid::randomBytes(),
            'payment_method_id' => Uuid::fromHexToBytes(self::METHOD),
            'technical_name'    => 'pcp_paypal_v2',
            'created_at'        => TransactionStore::now(),
        ];
        $this->db->insert('payone_commerce_platform_payment_profile', $values);
        $values['id'] = Uuid::randomBytes();
        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->db->insert('payone_commerce_platform_payment_profile', $values);
    }

    public function testCreationIsDurableAndRepeatedPayDoesNotCreateAnotherPayment(): void
    {
        $this->cases->expects(self::once())->method('create')->willReturnCallback(
            function ($request): CommerceCaseResultDto {
                self::assertSame('creating', $this->store->get(self::TX)['state']);
                self::assertSame('sw-' . self::TX, $request->merchantReference);
                self::assertSame(1198, $request->checkout->amount->amount);
                self::assertLessThanOrEqual(20, strlen($request->customer->merchantCustomerId));

                return $this->caseResult();
            },
        );
        $this->checkouts->expects(self::once())->method('get')->willReturn($this->checkout());
        self::assertSame('https://payments.example/continue', $this->pay());
        self::assertSame('https://payments.example/continue', $this->pay());
        self::assertSame('checkout-test', $this->store->get(self::TX)['checkout_id']);
        self::assertSame('in_progress', $this->coreState());
    }

    public function testPayoneReceivesShortReturnUrlThatRedirectsToTheShopwareReturnUrl(): void
    {
        // Shopware's finalize URL carries a signed JWT; PAYONE accepts at most 200 characters.
        $shopwareReturnUrl = 'https://shop.example/payment/finalize-transaction?_sw_payment_token=' . str_repeat('x', 800);
        $sentReturnUrl     = null;
        $this->cases->expects(self::once())->method('create')->willReturnCallback(
            function ($request) use (&$sentReturnUrl): CommerceCaseResultDto {
                $sentReturnUrl = $request->checkout->paymentMethod->returnUrl;

                return $this->caseResult();
            },
        );
        $this->checkouts->method('get')->willReturn($this->checkout());
        $this->pay($shopwareReturnUrl);

        self::assertIsString($sentReturnUrl);
        self::assertLessThanOrEqual(200, strlen($sentReturnUrl));
        self::assertMatchesRegularExpression('#^https://shop\.example/pcp/return/[a-f0-9]{32}$#', $sentReturnUrl);
        $controller = new PaymentReturnController($this->store);
        $response   = $controller->return(substr($sentReturnUrl, -32));
        self::assertSame($shopwareReturnUrl, $response->getTargetUrl());
        $this->expectException(NotFoundHttpException::class);
        $controller->return(str_repeat('0', 32));
    }

    public function testReturnLinkEndsWithTheReturnWindow(): void
    {
        $this->mapped();
        $token      = $this->store->issueReturnToken(self::TX, 'https://shop.example/payment/finalize-transaction?_sw_payment_token=jwt', 1800);
        $controller = new PaymentReturnController($this->store);
        self::assertSame('https://shop.example/payment/finalize-transaction?_sw_payment_token=jwt', $controller->return($token)->getTargetUrl());

        // Shopware's payment token behind the link is used up after finalize.
        $this->store->closeReturnWindow(self::TX);
        $this->assertThrows(fn () => $controller->return($token), NotFoundHttpException::class);

        // And it expires with the window, even if the customer never came back.
        $token = $this->store->issueReturnToken(self::TX, 'https://shop.example/payment/finalize-transaction?_sw_payment_token=jwt2', 0);
        $this->assertThrows(fn () => $controller->return($token), NotFoundHttpException::class);
    }

    public function testRetryOnAFailedTransactionStartsANewPayoneAttempt(): void
    {
        // Shopware reopens the failed transaction when the customer retries with the same payment method,
        // so the plugin sees the same order transaction again and must start a new commerce case.
        $references = [];
        $this->cases->expects(self::exactly(2))->method('create')->willReturnCallback(
            function ($request) use (&$references): CommerceCaseResultDto {
                $references[] = $request->merchantReference;

                return 1 === count($references)
                    ? new CommerceCaseResultDto('case-test', $request->merchantReference, null, [ $this->checkout('REJECTED', redirect: false) ], null)
                    : new CommerceCaseResultDto('case-retry', $request->merchantReference, null, [ $this->checkout() ], null);
            },
        );
        // PAYONE still reports the first attempt as rejected.
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED', redirect: false));
        $this->pay();
        self::assertSame('failed', $this->store->get(self::TX)['state']);

        self::assertSame('https://payments.example/continue', $this->pay());

        self::assertSame([ 'sw-' . self::TX, 'sw-' . self::TX . '-2' ], $references);
        self::assertLessThanOrEqual(40, strlen($references[1]));
        $record = $this->store->get(self::TX);
        self::assertSame('sw-' . self::TX . '-2', $record['merchant_reference']);
        self::assertSame('case-retry', $record['commerce_case_id']);
        self::assertSame('pending', $record['state']);
    }

    public function testOrderNumberWithPrefixIsSentAsMerchantReference(): void
    {
        $this->configValues['orderNumberAsMerchantReference'] = true;
        $this->configValues['merchantReferencePrefix']        = 'SHOP1-';
        $references = [];
        $payments   = [];
        $this->cases->expects(self::exactly(2))->method('create')->willReturnCallback(
            function ($request) use (&$references, &$payments): CommerceCaseResultDto {
                $references[] = $request->merchantReference;
                $payments[]   = $request->checkout?->orderReference?->merchantReference;

                return 1 === count($references)
                    ? new CommerceCaseResultDto('case-test', $request->merchantReference, null, [ $this->checkout('REJECTED', redirect: false) ], null)
                    : new CommerceCaseResultDto('case-retry', $request->merchantReference, null, [ $this->checkout() ], null);
            },
        );
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED', redirect: false));
        $this->pay();
        self::assertSame('failed', $this->store->get(self::TX)['state']);
        $this->pay();

        // A retry gets its own reference, both for the commerce case and the payment (max. 20 characters).
        self::assertSame([ 'SHOP1-TEST-1001', 'SHOP1-TEST-1001-2' ], $references);
        self::assertSame([ 'SHOP1-TEST-1001', 'SHOP1-TEST-1001-2' ], $payments);
        self::assertSame('SHOP1-TEST-1001-2', $this->store->get(self::TX)['merchant_reference']);
    }

    public function testSalesChannelPrefixFollowsTheGeneralPrefix(): void
    {
        $this->configValues['orderNumberAsMerchantReference']      = true;
        $this->configValues['merchantReferencePrefix']             = 'S1-';
        $this->configValues['merchantReferenceSalesChannelPrefix'] = 'DE-';
        $this->cases->expects(self::once())->method('create')->willReturnCallback(
            function ($request): CommerceCaseResultDto {
                self::assertSame('S1-DE-TEST-1001', $request->merchantReference);
                self::assertSame('S1-DE-TEST-1001', $request->checkout?->orderReference?->merchantReference);

                return new CommerceCaseResultDto('case-test', $request->merchantReference, null, [ $this->checkout() ], null);
            },
        );
        $this->pay();
    }

    public function testOrderNumberReferenceTakenByAnotherTransactionGetsTheNextSuffix(): void
    {
        $this->configValues['orderNumberAsMerchantReference'] = true;
        $this->configValues['merchantReferencePrefix']        = 'SHOP1-';
        // Another order (e.g. of another sales channel with its own number range) already uses the reference.
        $other      = Uuid::randomHex();
        $otherOrder = Uuid::randomHex();
        $this->db->insert('`order`', [ 'id' => Uuid::fromHexToBytes($otherOrder), 'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION) ]);
        $this->db->insert('order_transaction', [ 'id' => Uuid::fromHexToBytes($other), 'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'state_id' => $this->stateIds['open'] ]);
        $this->store->ensure(
            $other,
            [
                'order_id'          => $otherOrder,
                'sales_channel_id'  => self::CHANNEL,
                'payment_method_id' => self::METHOD,
                'merchant_id'       => 'merchant-test',
                'environment'       => 'test',
                'technical_name'    => 'pcp_paypal_v2',
                'amount'            => 100,
                'currency'          => 'EUR',
            ],
            'SHOP1-TEST-1001',
        );
        $this->cases->method('create')->willReturnCallback(
            fn ($request): CommerceCaseResultDto => new CommerceCaseResultDto('case-test', $request->merchantReference, null, [ $this->checkout() ], null),
        );
        $this->pay();

        self::assertSame('SHOP1-TEST-1001', $this->store->get($other)['merchant_reference']);
        self::assertSame('SHOP1-TEST-1001-2', $this->store->get(self::TX)['merchant_reference']);
    }

    public function testRetryAfterTheSwitchToLiveStartsTheNewAttemptInLive(): void
    {
        $this->cases->expects(self::exactly(2))->method('create')->willReturnOnConsecutiveCalls(
            new CommerceCaseResultDto('case-test', 'sw-' . self::TX, null, [ $this->checkout('REJECTED', redirect: false) ], null),
            new CommerceCaseResultDto('case-live', 'sw-' . self::TX . '-2', null, [ $this->checkout() ], null),
        );
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED', redirect: false));
        $this->pay();
        self::assertSame('test', $this->store->get(self::TX)['environment']);

        // The merchant goes live but keeps the test credentials configured.
        $this->configValues += [ 'environment' => 'live', 'apiKey' => 'live-key', 'apiSecret' => 'live-secret' ];
        $this->config->reset();
        $this->pay();

        $record = $this->store->get(self::TX);
        self::assertSame('live', $record['environment']);
        self::assertSame('case-live', $record['commerce_case_id']);
        self::assertSame('sw-' . self::TX . '-2', $record['merchant_reference']);
    }

    public function testWeroIsCheckedAgainstTheBillingCountryOfTheOrder(): void
    {
        // The fixture order is billed to Germany; this profile only allows France.
        $this->profile->setTechnicalName('pcp_wero');
        $this->profile->setExtraConfig([ 'allowedCountries' => [ 'FR' ] ]);
        $this->cases->expects(self::never())->method('create');

        $this->assertThrows(fn () => $this->pay(), \PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException::class);
        self::assertSame('new', $this->store->get(self::TX)['state']);
    }

    public function testRetryKeepsTheOldAttemptWhenPayoneReportsItSucceededAfterAll(): void
    {
        // Restarting overwrites the old attempt's PAYONE ids. If that attempt succeeded after all, its webhooks
        // could no longer be matched and the customer would pay twice, so PAYONE is asked before restarting.
        $this->cases->expects(self::once())->method('create')->willReturn(
            new CommerceCaseResultDto('case-test', 'sw-' . self::TX, null, [ $this->checkout('REJECTED', redirect: false) ], null),
        );
        $this->pay();
        self::assertSame('failed', $this->store->get(self::TX)['state']);
        $this->checkouts->method('get')->willReturn($this->checkout('PENDING_CAPTURE', redirect: false));

        $this->pay();

        $record = $this->store->get(self::TX);
        self::assertSame('authorized', $record['state']);
        self::assertSame('sw-' . self::TX, $record['merchant_reference']);
        self::assertSame('case-test', $record['commerce_case_id']);
    }

    public function testTimeoutIsRecoveredByReferenceWithoutRepeatingPost(): void
    {
        $this->cases->expects(self::once())->method('create')->willThrowException($this->timeout());
        $this->assertThrows(fn () => $this->pay(), PayoneCommunicationException::class);
        self::assertSame('unknown', $this->store->get(self::TX)['state']);
        $this->cases->expects(self::once())->method('search')->willReturnCallback(
            function ($request): CommerceCaseCollectionDto {
                self::assertSame('sw-' . self::TX, $request->merchantReference);

                return new CommerceCaseCollectionDto([ $this->caseResult() ]);
            },
        );
        $this->checkouts->expects(self::once())->method('get')->willReturn($this->checkout('CAPTURED', 1198));
        self::assertNull($this->pay());
        self::assertSame('paid', $this->coreState());
    }

    public function testUnresolvedTimeoutNeverReplaysCreate(): void
    {
        $this->cases->expects(self::once())->method('create')->willThrowException($this->timeout());
        $this->assertThrows(fn () => $this->pay(), PayoneCommunicationException::class);
        $this->cases->expects(self::once())->method('search')->willReturn(new CommerceCaseCollectionDto([]));
        $this->assertThrows(fn () => $this->pay(), \RuntimeException::class);
        self::assertSame('unknown', $this->store->get(self::TX)['state']);
    }

    public function testLockRejectsConcurrentWorkAndIsReleasedAfterAnException(): void
    {
        $this->mapped();
        $this->store->locked(
            self::TX,
            function (): void {
                $this->assertThrows(
                    fn () => $this->store->locked(self::TX, static fn () => null),
                    \RuntimeException::class,
                    409,
                );
            },
        );
        $this->assertThrows(
            fn () => $this->store->locked(self::TX, static fn () => throw new \RuntimeException('test')),
            \RuntimeException::class,
        );
        self::assertSame('released', $this->store->locked(self::TX, static fn () => 'released'));
    }

    public function testSecondAttemptForSameOrderCannotEnterCreating(): void
    {
        $this->mapped();
        $second = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        $this->db->insert(
            'order_transaction',
            [
                'id'         => Uuid::fromHexToBytes($second),
                'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'state_id'   => $this->stateIds['open'],
            ],
        );
        $this->store->ensure($second, $this->recordData());
        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->store->update($second, [ 'state' => 'creating' ]);
    }

    public function testExistingAmountCannotBeOverwritten(): void
    {
        $this->mapped();
        $data           = $this->recordData();
        $data['amount'] = 1;
        $this->assertThrows(fn () => $this->store->ensure(self::TX, $data), \RuntimeException::class);
        self::assertSame(1198, (int) $this->store->get(self::TX)['amount']);
    }

    public function testEditPageRendersNoPaymentFieldsForAMethodItDoesNotOffer(): void
    {
        // Shopware only offers methods with "after order" enabled here, but keeps the method of the failed
        // payment in the context. Its fields (e.g. the IBAN) must not appear for a method that cannot be chosen.
        $context = $this->createMock(SalesChannelContext::class);
        $method  = new PaymentMethodEntity();
        $method->setId(self::METHOD);
        $method->setTechnicalName('pcp_debit');
        $context->method('getPaymentMethod')->willReturn($method);
        $context->method('getSalesChannelId')->willReturn(self::CHANNEL);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $context->method('getLanguageInfo')->willReturn(new \Shopware\Core\System\SalesChannel\Context\LanguageInfo('English', 'en-GB'));
        $subscriber = new \PayoneCommercePlatform\Shopware6\Subscriber\CheckoutSubscriber(
            new \PayoneCommercePlatform\Shopware6\Integration\Storefront\CheckoutOptions(
                $this->settings,
                $this->guard,
                \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
                \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::locator(),
            ),
            new NullLogger(),
        );
        $offered = new PaymentMethodEntity();
        $offered->setId(Uuid::randomHex());
        $offered->setTechnicalName('payment_cashpayment');
        $page = new \Shopware\Storefront\Page\Account\Order\AccountEditOrderPage();
        $page->setOrder($this->transaction->getOrder());
        $page->setPaymentMethods(new \Shopware\Core\Checkout\Payment\PaymentMethodCollection([ $offered ]));

        $subscriber->edit(
            new \Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent($page, $context, $this->request),
        );

        self::assertNull($page->getExtension('pcp'));
    }

    public function testChangingPaymentUsesTheOriginalOrderCurrencyAndBillingCountry(): void
    {
        $context = $this->createMock(SalesChannelContext::class);
        $method  = new PaymentMethodEntity();
        $method->setId(self::METHOD);
        $method->setTechnicalName('pcp_paypal_v2');
        $currency = new CurrencyEntity();
        $currency->setIsoCode('USD');
        $context->method('getPaymentMethod')->willReturn($method);
        $context->method('getSalesChannelId')->willReturn(self::CHANNEL);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $context->method('getCurrency')->willReturn($currency);
        $context->method('getLanguageInfo')->willReturn(new \Shopware\Core\System\SalesChannel\Context\LanguageInfo('English', 'en-GB'));
        $options = new \PayoneCommercePlatform\Shopware6\Integration\Storefront\CheckoutOptions(
            $this->settings,
            $this->guard,
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
            \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::locator(),
        );
        $subscriber = new \PayoneCommercePlatform\Shopware6\Subscriber\CheckoutSubscriber($options, new NullLogger());
        $criteria   = new Criteria();
        $subscriber->orderCriteria(
            new \Shopware\Storefront\Event\RouteRequest\OrderRouteRequestEvent(
                $this->request,
                $this->request,
                $context,
                $criteria,
            ),
        );
        self::assertArrayHasKey('currency', $criteria->getAssociations());
        $order = $this->transaction->getOrder();
        $order->getBillingAddress()->getCountry()->setIso('AT');
        $page = new \Shopware\Storefront\Page\Account\Order\AccountEditOrderPage();
        $page->setOrder($order);
        $page->setPaymentMethods(new \Shopware\Core\Checkout\Payment\PaymentMethodCollection([ $method ]));
        $subscriber->edit(
            new \Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent(
                $page,
                $context,
                $this->request,
            ),
        );
        self::assertSame('EUR', $page->getExtension('pcp')->get('currency'));
        self::assertSame('AT', $page->getExtension('pcp')->get('countryCode'));
        self::assertSame(1198, $page->getExtension('pcp')->get('amount'));
        $unloadedOrder = new OrderEntity();
        $unloadedOrder->setId(self::ORDER);
        $unloadedOrder->setAmountTotal(11.98);
        $page->setOrder($unloadedOrder);
        $subscriber->edit(
            new \Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent(
                $page,
                $context,
                $this->request,
            ),
        );
        self::assertTrue($page->getExtension('pcp')->get('unavailable'));
    }

    public function testForeignCheckoutAmountIsRejectedBeforeStateChanges(): void
    {
        $this->mapped();
        $this->assertThrows(
            fn () => $this->payments->saveCheckout(
                $this->store->get(self::TX),
                $this->checkout(
                    'CAPTURED',
                    1,
                    amount: 1,
                ),
                Context::createDefaultContext(),
            ),
            \RuntimeException::class,
        );
        self::assertSame('pending', $this->store->get(self::TX)['state']);
        self::assertSame('open', $this->coreState());
    }
}
