<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler\PayPalV2PaymentHandler;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Payment\Cart\PaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\PaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

trait FinalizationFlowTests
{
    public function testRejectionDuringCustomerReturnLeavesTheStateTransitionToShopware(): void
    {
        // Shopware transitions the transaction itself ("fail"/"cancel") when finalize() throws.
        // If the plugin had already cancelled it, Shopware's transition would be illegal and the customer gets a 500.
        $this->mapped();
        $this->store->issueReturnToken(self::TX, 'https://shop.example/return', 1800);
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED'));
        $log = new TestHandler();

        try {
            $this->handler(new Logger('pcp', [ $log ]))->finalize(
                $this->request,
                new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
                Context::createDefaultContext(),
            );
            self::fail('A rejected payment must interrupt finalization.');
        } catch (PaymentException $exception) {
            self::assertSame(PaymentException::PAYMENT_ASYNC_PROCESS_INTERRUPTED, $exception->getErrorCode());
        }
        self::assertSame('failed', $this->store->get(self::TX)['state']);
        self::assertSame('open', $this->coreState());
        // A rejection (e.g. the customer cancelled at PayPal) is an expected outcome, not a plugin error.
        self::assertTrue($log->hasWarningThatContains('PAYONE payment was rejected.'));
        self::assertFalse($log->hasErrorRecords());
    }

    public function testRejectionWithoutRedirectInterruptsPaymentInsteadOfReportingSuccess(): void
    {
        // Methods without redirect (e.g. SEPA direct debit) are finalized inside pay(). A rejection there
        // must reach Shopware, otherwise the customer sees the order confirmation for an unpaid order.
        $rejected = $this->checkout('REJECTED', redirect: false);
        $this->cases->method('create')->willReturn(
            new CommerceCaseResultDto('case-test', 'sw-' . self::TX, null, [ $rejected ], null),
        );
        $this->checkouts->method('get')->willReturn($rejected);
        $this->request->request->set(
            'pcpPayment',
            [ 'csrf' => $this->guard->token($this->request, self::CHANNEL, self::METHOD) ],
        );
        $log = new TestHandler();

        try {
            $this->handler(new Logger('pcp', [ $log ]))->pay(
                $this->request,
                new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
                Context::createDefaultContext(),
                null,
            );
            self::fail('A rejected payment must interrupt pay().');
        } catch (PaymentException $exception) {
            self::assertSame(PaymentException::PAYMENT_ASYNC_PROCESS_INTERRUPTED, $exception->getErrorCode());
        }
        self::assertSame('failed', $this->store->get(self::TX)['state']);
        self::assertSame('open', $this->coreState());
        self::assertTrue($log->hasWarningThatContains('PAYONE payment was rejected.'));
        self::assertFalse($log->hasErrorRecords());
    }

    public function testPaymentWithoutRedirectDoesNotKeepTheReturnWindowOpen(): void
    {
        $pending = $this->checkout('PENDING_CAPTURE', redirect: false);
        $this->cases->method('create')->willReturn(
            new CommerceCaseResultDto('case-test', 'sw-' . self::TX, null, [ $pending ], null),
        );
        $this->checkouts->method('get')->willReturn($pending);
        $this->request->request->set(
            'pcpPayment',
            [ 'csrf' => $this->guard->token($this->request, self::CHANNEL, self::METHOD) ],
        );

        self::assertNull($this->handler()->pay(
            $this->request,
            new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
            Context::createDefaultContext(),
            null,
        ));

        // A later rejection is applied right away instead of after Shopware's 30 minute return window.
        self::assertFalse($this->store->awaitsCustomerReturn(self::TX));
    }

    public function testRejectionAfterTheReturnWindowIsAppliedBySync(): void
    {
        // Abandoned redirects: the customer never comes back, so the plugin has to resolve the state itself.
        $this->mapped();
        $this->store->issueReturnToken(self::TX, 'https://shop.example/return', 0);
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED'));

        $this->payments->refresh(self::TX, Context::createDefaultContext());

        self::assertSame('failed', $this->store->get(self::TX)['state']);
        self::assertNotSame('open', $this->coreState());
    }

    public function testRejectionDuringTheReturnWindowIsResyncedWhenTheWindowEnds(): void
    {
        // The customer may never come back (closed tab), so the skipped rejection must not wait for the daily sync.
        $this->mapped();
        $this->store->issueReturnToken(self::TX, 'https://shop.example/return', 1800);
        $this->checkouts->method('get')->willReturn($this->checkout('REJECTED'));

        $this->payments->refresh(self::TX, Context::createDefaultContext());

        self::assertSame('open', $this->coreState());
        $windowEnd = $this->db->fetchOne(
            'SELECT return_pending_until FROM payone_commerce_platform_transaction WHERE order_transaction_id = ?',
            [ Uuid::fromHexToBytes(self::TX) ],
        );
        self::assertSame($windowEnd, $this->store->get(self::TX)['next_sync_at']);
    }

    public function testRejectionReportedAfterTheCustomerReturnedIsAppliedBySync(): void
    {
        // Wero: the customer cancels at the provider and returns before PAYONE reports the rejection.
        // Once finalize() has run, Shopware no longer transitions the transaction, so sync has to.
        $this->mapped();
        $this->store->issueReturnToken(self::TX, 'https://shop.example/return', 1800);
        $this->checkouts->method('get')->willReturnOnConsecutiveCalls(
            $this->checkout(),
            $this->checkout('REJECTED'),
        );
        $this->handler()->finalize(
            $this->request,
            new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
            Context::createDefaultContext(),
        );

        $this->payments->refresh(self::TX, Context::createDefaultContext());

        self::assertSame('failed', $this->store->get(self::TX)['state']);
        // The profile maps a failed payment to the "cancel" transition.
        self::assertSame('cancelled', $this->coreState());
    }

    private function handler(LoggerInterface $logger = new NullLogger()): PayPalV2PaymentHandler
    {
        return new PayPalV2PaymentHandler($this->handlerServices($logger));
    }

    public function testFinalizeTimeoutKeepsUnconfirmedTransactionPending(): void
    {
        $this->mapped();
        $this->checkouts->expects(self::once())->method('get')->willThrowException($this->timeout());
        $handler = new PayPalV2PaymentHandler($this->handlerServices());
        $handler->finalize(
            $this->request,
            new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
            Context::createDefaultContext(),
        );
        self::assertSame('pending', $this->store->get(self::TX)['state']);
        self::assertSame('open', $this->coreState());
    }
    public function testFinalizeTimeoutDoesNotReplaceAConfirmedChargebackWithFailure(): void
    {
        $this->mapped();
        $this->store->update(self::TX, [ 'state' => 'chargeback' ]);
        $this->db->update(
            'order_transaction',
            [ 'state_id' => $this->stateIds['chargeback'] ],
            [ 'id' => Uuid::fromHexToBytes(self::TX) ],
        );
        $this->checkouts->expects(self::once())->method('get')->willThrowException($this->timeout());
        $handler = new PayPalV2PaymentHandler($this->handlerServices());
        $handler->finalize(
            $this->request,
            new PaymentTransactionStruct(self::TX, 'https://shop.example/return'),
            Context::createDefaultContext(),
        );
        self::assertSame('chargeback', $this->coreState());
        self::assertSame('chargeback', $this->store->get(self::TX)['state']);
    }
    public function testHistoricalSettledPaymentsStopDailyPollingButUnresolvedPaymentsStayScheduled(): void
    {
        $this->mapped();
        $this->db->update(
            'payone_commerce_platform_transaction',
            [ 'created_at' => '2026-08-01 00:00:00.000' ],
            [ 'order_transaction_id' => Uuid::fromHexToBytes(self::TX) ],
        );
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('CAPTURED', 1198),
            Context::createDefaultContext(),
        );
        self::assertNull($this->store->get(self::TX)['next_sync_at']);
        $this->payments->saveCheckout(
            $this->store->get(self::TX),
            $this->checkout('PENDING_CAPTURE'),
            Context::createDefaultContext(),
        );
        self::assertNotNull($this->store->get(self::TX)['next_sync_at']);
    }

    public function testAuthorizedPaymentsAreRecheckedHourlyUnlessAnOperationIsOpen(): void
    {
        // An authorization only changes through the plugin's own operations (which resync right away),
        // webhooks or rare portal/expiry events, so polling it every minute only costs API calls.
        $this->mapped();
        $secondsToSync = function (): int {
            $this->payments->saveCheckout(
                $this->store->get(self::TX),
                $this->checkout('PENDING_CAPTURE'),
                Context::createDefaultContext(),
            );

            return (int) $this->db->fetchOne(
                'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(3), next_sync_at) FROM payone_commerce_platform_transaction WHERE order_transaction_id = ?',
                [ Uuid::fromHexToBytes(self::TX) ],
            );
        };

        self::assertGreaterThan(3500, $secondsToSync());
        self::assertSame('authorized', $this->store->get(self::TX)['state']);
        $this->operations->create(Uuid::randomHex(), self::TX, 'capture', str_repeat('0', 64), [ 'items' => [ self::ITEM => 1 ] ], [], 'accepted');
        self::assertLessThanOrEqual(60, $secondsToSync());
    }
}
