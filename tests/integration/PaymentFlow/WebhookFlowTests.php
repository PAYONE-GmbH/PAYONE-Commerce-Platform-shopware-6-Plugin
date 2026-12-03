<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use Shopware\Core\Framework\Context;

trait WebhookFlowTests
{
    public function testSignedWebhookAsksPayoneForTheStateAndIsIdempotent(): void
    {
        $this->mapped();
        // One GET per stored event: the duplicate asks nothing.
        $this->checkouts->expects(self::exactly(2))->method('get')->willReturn($this->checkout('CAPTURED', 1198));
        $processor = $this->webhooks();
        $body      = $this->event(
            'event-1',
            '2026-10-06T12:00:00Z',
            1198,
        );
        $processor->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        // Known within the webhook request, e.g. when the customer never returns to the shop.
        self::assertSame('paid', $this->coreState());
        self::assertSame('paid', $this->store->get(self::TX)['state']);
        self::assertArrayNotHasKey('needsRefresh', $this->store->get(self::TX)['snapshot']);
        $processor->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        $old = $this->event(
            'event-old',
            '2026-10-06T11:00:00Z',
            0,
        );
        $processor->process(
            $old,
            'test-key',
            $this->signature($old),
        );
        self::assertSame('paid', $this->coreState());
        self::assertSame(
            2,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
        self::assertStringNotContainsString(
            'apiSecret',
            (string) $this->db->fetchOne('SELECT snapshot FROM payone_commerce_platform_transaction'),
        );
    }
    public function testASignedCapturedEventDoesNotMarkAnUnpaidOrderAsPaid(): void
    {
        $this->mapped();
        // The API secret can leak via system_config:read, so a signature proves nothing about the payment.
        $this->checkouts->expects(self::once())->method('get')->willReturn($this->checkout());
        $body = $this->event(
            'forged',
            gmdate('Y-m-d\\TH:i:s\\Z'),
            1198,
        );
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame('in_progress', $this->coreState());
        self::assertSame('pending', $this->store->get(self::TX)['state']);
    }
    public function testWebhookIsKeptForTheSyncTaskWhenPayoneDoesNotAnswer(): void
    {
        $this->mapped();
        $this->checkouts->expects(self::once())->method('get')->willThrowException($this->timeout());
        $body = $this->event(
            'event-1',
            gmdate('Y-m-d\\TH:i:s\\Z'),
            1198,
        );
        // No exception: PAYONE must not redeliver the event because its own API did not answer.
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame('open', $this->coreState());
        self::assertTrue($this->store->get(self::TX)['snapshot']['needsRefresh']);
        self::assertLessThanOrEqual(gmdate('Y-m-d H:i:s.999'), $this->store->get(self::TX)['next_sync_at']);
        self::assertSame(
            1,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
    }
    public function testWebhookIdCannotBeReusedWithAnotherSignedBody(): void
    {
        $this->mapped();
        $processor = $this->webhooks();
        $body      = $this->event(
            'event-1',
            '2026-10-06T12:00:00Z',
            1198,
        );
        $processor->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        $changed = $this->event(
            'event-1',
            '2026-10-06T12:00:00Z',
            1,
        );
        $this->assertThrows(
            fn () => $processor->process(
                $changed,
                'test-key',
                $this->signature($changed),
            ),
            \InvalidArgumentException::class,
            409,
        );
        self::assertSame(
            1,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
    }
    public function testPaymentOnlyWebhookResolvesByReferenceAndReadsAggregate(): void
    {
        $this->mapped();
        $body = \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create()->encode(
            [
                'id'         => 'payment-only',
                'merchantId' => 'merchant-test',
                'created'    => '2026-10-06T12:00:00Z',
                'type'       => 'payment.captured',
                'payment'    => [
                    'id'            => 'payment-test',
                    'status'        => 'CAPTURED',
                    'paymentOutput' => [
                        'references' => [
                            'merchantReference' => substr(
                                self::TX,
                                0,
                                20,
                            ),
                        ],
                    ],
                ],
            ],
        );
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame('pending', $this->store->get(self::TX)['state']);
        self::assertSame('payment-test', $this->store->get(self::TX)['payment_id']);
        $this->checkouts->expects(self::once())->method('get')->willReturn($this->checkout('CAPTURED', 1198));
        $this->payments->finalize(self::TX, Context::createDefaultContext());
        self::assertSame('paid', $this->coreState());
    }
    public function testUnrelatedMerchantEventIsAcknowledgedAndBadTimestampIsRejected(): void
    {
        $body = str_replace(
            'checkout-test',
            'foreign-checkout',
            $this->event(
                'unrelated',
                '2026-10-06T12:00:00Z',
                1198,
            ),
        );
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
        $invalid = $this->event(
            'invalid-date',
            'yesterday',
            1198,
        );
        $this->assertThrows(
            fn () => $this->webhooks()->process(
                $invalid,
                'test-key',
                $this->signature($invalid),
            ),
            \InvalidArgumentException::class,
            400,
        );
    }
    public function testCheckoutWebhookWithoutCaptureStatusDoesNotTurnAuthorizationIntoPaid(): void
    {
        $this->mapped();
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('PENDING_CAPTURE'),
            Context::createDefaultContext(),
        );
        self::assertSame('authorized', $this->coreState());
        $body = $this->event(
            'captured-checkout',
            gmdate('Y-m-d\\TH:i:s\\Z', time() + 60),
            1198,
        );
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame('authorized', $this->coreState());
        self::assertTrue($this->store->get(self::TX)['snapshot']['needsRefresh']);
        $this->checkouts->expects(self::once())->method('get')->willReturn($this->checkout('CAPTURED', 1198));
        $this->payments->refresh(self::TX, Context::createDefaultContext());
        self::assertSame('paid', $this->coreState());
    }
    public function testWebhookOlderThanTheLastSyncDoesNotRollTheStateBack(): void
    {
        $this->mapped();
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('CANCELLED', redirect: false),
            Context::createDefaultContext(),
        );
        self::assertSame('cancelled', $this->coreState());
        $scheduled = $this->store->get(self::TX)['next_sync_at'];
        // Created before the GET, delivered after it, e.g. redelivered after the shop answered 503.
        $body = $this->event(
            'late-capture',
            gmdate('Y-m-d\\TH:i:s\\Z', time() - 60),
            1198,
        );
        $this->webhooks()->process(
            $body,
            'test-key',
            $this->signature($body),
        );
        self::assertSame('cancelled', $this->coreState());
        self::assertSame('cancelled', $this->store->get(self::TX)['state']);
        // Not applied, but a GET checks whether it still says anything new.
        self::assertLessThan($scheduled, $this->store->get(self::TX)['next_sync_at']);
        self::assertSame(
            1,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
    }
    public function testOutdatedPaidStateDoesNotUndoARefund(): void
    {
        $this->mapped();
        $this->db->update(
            'order_transaction',
            [ 'state_id' => $this->stateIds['refunded_partially'] ],
            [ 'id' => \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes(self::TX) ],
        );

        $this->states->apply(
            $this->store->get(self::TX),
            \PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot::fromDto($this->checkout('CAPTURED', 1198)),
            Context::createDefaultContext(),
        );

        // Core allows refunded_partially -> reopen -> open -> paid, so only the guard keeps the refund.
        self::assertSame('refunded_partially', $this->coreState());
    }
    public function testCancellationOfAFailedPaymentNeverPassesThroughPaid(): void
    {
        $this->mapped();
        $this->db->update(
            'order_transaction',
            [ 'state_id' => $this->stateIds['failed'] ],
            [ 'id' => \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes(self::TX) ],
        );

        $this->states->apply(
            $this->store->get(self::TX),
            \PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot::fromDto($this->checkout('CANCELLED', redirect: false)),
            Context::createDefaultContext(),
        );

        // failed -> paid -> cancel would fire paid flows (e.g. download release) for an unpaid order.
        self::assertSame('failed', $this->coreState());
        self::assertSame([], $this->transitions);
    }
    public function testOnlyCollectedMoneyMayPassThroughPaid(): void
    {
        $this->mapped();
        // A status mapping other than the default "cancel", as a merchant can configure it.
        $this->configValues['statusFailed'] = 'fail';
        $this->db->update(
            'order_transaction',
            [ 'state_id' => $this->stateIds['chargeback'] ],
            [ 'id' => \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes(self::TX) ],
        );

        // The core only gets from chargeback to "fail" by way of paid. Rather no transition than that one.
        $this->assertThrows(
            fn () => $this->states->apply(
                $this->store->get(self::TX),
                [ 'status' => 'REJECTED' ],
                Context::createDefaultContext(),
            ),
            \RuntimeException::class,
        );
        self::assertSame('chargeback', $this->coreState());
        self::assertSame([], $this->transitions);
    }
    public function testAnAuthorizationSurvivesAnIntermediatePayoneStatus(): void
    {
        $this->mapped();
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('PENDING_CAPTURE'),
            Context::createDefaultContext(),
        );
        self::assertSame('authorized', $this->coreState());
        $this->transitions = [];

        // Maps to "pending", which the core only reaches from authorized by way of paid.
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('CAPTURE_REQUESTED'),
            Context::createDefaultContext(),
        );

        self::assertSame('authorized', $this->coreState());
        self::assertSame([], $this->transitions);
    }
    public function testRefundOfAFailedPaymentStillReachesRefunded(): void
    {
        $this->mapped();
        $this->db->update(
            'order_transaction',
            [ 'state_id' => $this->stateIds['failed'] ],
            [ 'id' => \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes(self::TX) ],
        );

        $this->states->apply(
            $this->store->get(self::TX),
            [ 'status' => 'REFUNDED' ],
            Context::createDefaultContext(),
        );

        // Money was collected outside the shop's view, so the detour over paid is correct here.
        self::assertSame('refunded', $this->coreState());
        self::assertSame([ 'paid', 'refund' ], $this->transitions);
    }
    public function testRejectedWebhooksAreLoggedOncePerWindow(): void
    {
        $logger = new \Monolog\Logger('pcp', [new \PayoneCommercePlatform\Shopware6\Monolog\DatabaseHandler(
            $this->requests,
            $this->db,
            $this->config,
            \PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory::create(),
            new \PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer(),
        )]);
        $processor = $this->webhooks($logger);
        $reject    = function () use ($processor): void {
            // The endpoint is public, so anyone can send these without a valid key or signature.
            foreach ([ '', 'unknown-key', 'test-key' ] as $keyId) {
                $this->assertThrows(
                    fn () => $processor->process('{}', $keyId, 'invalid'),
                    \InvalidArgumentException::class,
                    401,
                );
            }
        };
        $rows = fn (): int => (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM payone_commerce_platform_log WHERE message LIKE 'PAYONE webhook signature rejected%'",
        );

        $reject();
        self::assertSame(1, $rows());

        $this->db->executeStatement('UPDATE payone_commerce_platform_log SET created_at = created_at - INTERVAL 6 MINUTE');
        $reject();
        self::assertSame(2, $rows());
    }
    public function testWebhookKeysOfProfilesAreFoundWithOwnAndInheritedKeys(): void
    {
        $profile = fn (string|null $channel, string $testKey, string $testSecret) => $this->db->insert('payone_commerce_platform_payment_profile', [
            'id'                => \Shopware\Core\Framework\Uuid\Uuid::randomBytes(),
            'payment_method_id' => \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes(self::METHOD),
            'sales_channel_id'  => null === $channel ? null : \Shopware\Core\Framework\Uuid\Uuid::fromHexToBytes($channel),
            'technical_name'    => 'pcp_paypal_v2',
            'merchant_id'       => 'inherit',
            'api_key'           => 'inherit',
            'api_secret'        => 'inherit',
            'test_api_key'      => $testKey,
            'test_api_secret'   => $testSecret,
            'created_at'        => \PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore::now(),
        ]);
        // Inherits the configured key "test-key" but has its own secret.
        $profile(null, 'inherit', 'inherited-key-secret');
        $profile(self::CHANNEL, 'own-key', 'own-key-secret');
        $keys    = new \PayoneCommercePlatform\Shopware6\Integration\Security\WebhookKeyResolver($this->db, $this->config);
        $secrets = fn (string $keyId): array => array_column($keys->candidates($keyId), 'secret');

        self::assertContains('inherited-key-secret', $secrets('test-key'));
        self::assertSame([ 'own-key-secret' ], $secrets('own-key'));
        self::assertSame([], $secrets('unknown-key'));
    }
    public function testWebhookSignatureAndMerchantAreCheckedBeforePersisting(): void
    {
        $this->mapped();
        $processor = $this->webhooks();
        $this->assertThrows(
            fn () => $processor->process(
                'not-json',
                'test-key',
                'invalid',
            ),
            \InvalidArgumentException::class,
            401,
        );
        $foreign = str_replace(
            'merchant-test',
            'foreign-merchant',
            $this->event(
                'foreign',
                '2026-10-06T12:00:00Z',
                1198,
            ),
        );
        $this->assertThrows(
            fn () => $processor->process(
                $foreign,
                'test-key',
                $this->signature($foreign),
            ),
            \InvalidArgumentException::class,
            401,
        );
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_webhook'),
        );
    }
}
