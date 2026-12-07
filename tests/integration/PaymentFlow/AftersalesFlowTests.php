<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use PayoneCommercePlatform\Shopware6\Controller\OrderPaymentController;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PausePaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PaymentOperationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneApiException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneCommunicationException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Tests\Unit\JsonSerializerFactory;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;

trait AftersalesFlowTests
{
    public function testCaptureUsesRemoteItemIdAndRepeatedOperationDoesNotDeliverAgain(): void
    {
        $this->mapped();
        $this->checkouts->expects(self::exactly(2))->method('get')->willReturnOnConsecutiveCalls(
            $this->checkout(),
            $this->checkout(
                'CAPTURED',
                499,
                itemStatuses: [
                    [ 'status' => 'DELIVERED', 'quantity' => 1 ],
                    [ 'status' => 'ORDERED', 'quantity' => 1 ],
                ],
            ),
        );
        $this->orders->expects(self::once())->method('deliver')->willReturnCallback(
            static function ($request): DeliveryResultDto {
                self::assertSame('remote-item', $request->items[0]->payoneItemId);
                self::assertSame(1, $request->items[0]->quantity);

                return new DeliveryResultDto(
                    'capture-test',
                    new MoneyDto(499, 'EUR'),
                    'CAPTURED',
                    null,
                    [],
                );
            },
        );
        $service   = $this->aftersales();
        $operation = Uuid::randomHex();
        $service->execute(
            self::TX,
            'capture',
            $operation,
            [ self::ITEM => 1 ],
            false,
            '',
            Context::createDefaultContext(),
        );
        $service->execute(
            self::TX,
            'capture',
            $operation,
            [ self::ITEM => 1 ],
            false,
            '',
            Context::createDefaultContext(),
        );
        self::assertSame(
            'completed',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
        $this->assertThrows(
            fn () => $service->execute(
                self::TX,
                'capture',
                $operation,
                [ self::ITEM => 2 ],
                false,
                '',
                Context::createDefaultContext(),
            ),
            \InvalidArgumentException::class,
            409,
        );
    }
    public function testOvercaptureDoesNotSendMutation(): void
    {
        $this->mapped();
        $this->checkouts->method('get')->willReturn($this->checkout());
        $this->orders->expects(self::never())->method('deliver');
        $this->assertThrows(
            fn () => $this->aftersales()->execute(
                self::TX,
                'capture',
                Uuid::randomHex(),
                [ self::ITEM => 3 ],
                false,
                '',
                Context::createDefaultContext(),
            ),
            \InvalidArgumentException::class,
        );
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_operation'),
        );
    }

    public function testAdminApiTellsRejectedFromIneligibleAndUnresolvedOperations(): void
    {
        // The admin needs to know whether PAYONE was called at all and whether the outcome is final,
        // otherwise every failure reads "unresolved, reconcile first".
        $this->mapped();
        $this->checkouts->method('get')->willReturn($this->checkout('PENDING_CAPTURE'));
        $this->orders->method('deliver')->willReturnOnConsecutiveCalls(
            self::throwException(new PayoneApiException('Rejected', 400, '/deliver', 'POST')),
            self::throwException($this->timeout()),
        );
        $controller = new OrderPaymentController(
            $this->store,
            $this->payments,
            $this->aftersales(),
            $this->operations,
            $this->queue,
            new PaymentProfileResolver($this->createMock(EntityRepository::class), $this->config, \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::registry(), \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::denormalizers()),
            JsonSerializerFactory::create(),
            \PayoneCommercePlatform\Shopware6\Tests\Unit\PaymentHandlerFactory::registry(),
        );
        $controller->setContainer(new Container());
        $call = fn (string $action, array $items): int => $controller->action(
            self::TX,
            $action,
            new Request(content: json_encode([ 'operationId' => Uuid::randomHex(), 'items' => $items, 'final' => false, 'reason' => '' ])),
            Context::createDefaultContext(),
        )->getStatusCode();

        self::assertSame(400, $call('refund', []));
        self::assertSame(422, $call('capture', []));
        self::assertSame(503, $call('capture', []));
    }
    public function testTimedOutCaptureIsBlockedUntilReadConfirmsItsEffect(): void
    {
        $this->mapped();
        $this->checkouts->method('get')->willReturnOnConsecutiveCalls(
            $this->checkout(),
            $this->checkout(
                'CAPTURED',
                1198,
                itemStatus: 'DELIVERED',
            ),
        );
        $this->orders->expects(self::once())->method('deliver')->willThrowException($this->timeout());
        $operation = Uuid::randomHex();
        $service   = $this->aftersales();
        $this->assertThrows(
            fn () => $service->execute(
                self::TX,
                'capture',
                $operation,
                [],
                false,
                '',
                Context::createDefaultContext(),
            ),
            PayoneCommunicationException::class,
        );
        self::assertSame(
            'unknown',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
        $this->assertThrows(
            fn () => $service->execute(
                self::TX,
                'capture',
                Uuid::randomHex(),
                [],
                false,
                '',
                Context::createDefaultContext(),
            ),
            \RuntimeException::class,
            409,
        );
        $this->payments->refresh(self::TX, Context::createDefaultContext());
        self::assertSame(
            'completed',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
        $service->execute(
            self::TX,
            'capture',
            $operation,
            [],
            false,
            '',
            Context::createDefaultContext(),
        );
    }
    public function testPauseRequiresConfirmationAndThenRefundUsesExecution(): void
    {
        $this->profile->setTechnicalName('pcp_secured_invoice');
        $this->mapped('pcp_secured_invoice');
        $captured = $this->checkout(
            'CAPTURED',
            1198,
            itemStatus: 'DELIVERED',
        );
        $paused = $this->checkout(
            'PAUSED',
            1198,
            itemStatus: 'DELIVERED',
            actions: [ 'PAYMENT_EXECUTION' ],
        );
        $refunded = $this->checkout(
            'PAUSED',
            1098,
            100,
            'DELIVERED',
            [ 'PAYMENT_EXECUTION' ],
        );
        $this->checkouts->method('get')->willReturnOnConsecutiveCalls(
            $captured,
            $captured,
            $paused,
            $paused,
            $refunded,
        );
        $this->executions->expects(self::once())->method('pause')->willReturnCallback(
            function (): PausePaymentResultDto {
                self::assertSame('execution', $this->store->get(self::TX)['payment_flow']);

                return new PausePaymentResultDto('PAUSED');
            },
        );
        $this->executions->expects(self::once())->method('refund')->willReturnCallback(
            static function ($request): PaymentOperationResultDto {
                self::assertSame(100, $request->amount->amount);

                return new PaymentOperationResultDto(
                    'refund-test',
                    new MoneyDto(100, 'EUR'),
                    'REFUNDED',
                    null,
                );
            },
        );
        $this->orders->expects(self::never())->method('return');
        $service = $this->aftersales();
        $this->assertThrows(
            fn () => $service->execute(
                self::TX,
                'pause',
                Uuid::randomHex(),
                [],
                false,
                '',
                Context::createDefaultContext(),
            ),
            \InvalidArgumentException::class,
        );
        $service->execute(
            self::TX,
            'pause',
            Uuid::randomHex(),
            [],
            false,
            '',
            Context::createDefaultContext(),
            acceptExecutionFlow: true,
        );
        self::assertSame('paid', $this->store->get(self::TX)['state']);
        $service->execute(
            self::TX,
            'refund',
            Uuid::randomHex(),
            [],
            false,
            '',
            Context::createDefaultContext(),
            refundAmount: 100,
        );
        self::assertSame('refunded_partially', $this->coreState());
    }

    public function testAmountRefundsTrackTheSelectedItemsBecausePayoneDoesNot(): void
    {
        // Payment Execution refunds leave the PCP item statuses untouched, so the plugin has to remember
        // which quantities were refunded to keep offering only the remainder.
        $this->mapped('pcp_debit');
        $this->checkouts->method('get')->willReturnOnConsecutiveCalls(
            $this->checkout('CAPTURED', 1198, eventType: 'SALE'),
            $this->checkout('CAPTURED', 1198, eventType: 'SALE'),
            $this->checkout('CAPTURED', 699, 499, eventType: 'SALE'),
            $this->checkout('CAPTURED', 699, 499, eventType: 'SALE'),
            $this->checkout('CAPTURED', 699, 499, eventType: 'SALE'),
        );
        $this->executions->method('refund')->willReturn(
            new PaymentOperationResultDto('refund-test', new MoneyDto(499, 'EUR'), 'REFUNDED', null),
        );
        $this->payments->refresh(self::TX, Context::createDefaultContext());
        $refund = fn (array $items, int $amount) => $this->aftersales()->execute(
            self::TX,
            'refund',
            Uuid::randomHex(),
            $items,
            false,
            '',
            Context::createDefaultContext(),
            refundAmount: $amount,
        );

        $refund([ self::ITEM => 1 ], 499);

        self::assertSame([ self::ITEM => 1 ], $this->operations->refundedQuantities(self::TX));
        $this->assertThrows(fn () => $refund([ self::ITEM => 2 ], 699), \InvalidArgumentException::class);
        $this->assertThrows(fn () => $refund([ 'unknown-item' => 1 ], 100), \InvalidArgumentException::class);
    }

    public function testCapturedSaleIsRefundedByAmountBecauseItsItemsAreNeverDelivered(): void
    {
        // A SALE (e.g. SEPA direct debit) collects the money while PAYONE keeps the items ORDERED, so an
        // Order Management return is rejected ("not in status DELIVERED"); only Payment Execution can refund it.
        $this->mapped('pcp_debit');
        $sale = $this->checkout('CAPTURED', 1198, eventType: 'SALE');
        $this->checkouts->method('get')->willReturn($sale);

        $this->payments->refresh(self::TX, Context::createDefaultContext());

        self::assertSame('execution', $this->store->get(self::TX)['payment_flow']);
        $this->orders->expects(self::never())->method('return');
        $this->executions->expects(self::once())->method('refund')->willReturnCallback(
            static function ($request): PaymentOperationResultDto {
                self::assertSame(500, $request->amount->amount);

                return new PaymentOperationResultDto('refund-test', new MoneyDto(500, 'EUR'), 'REFUNDED', null);
            },
        );
        $this->aftersales()->execute(
            self::TX,
            'refund',
            Uuid::randomHex(),
            [],
            false,
            '',
            Context::createDefaultContext(),
            refundAmount: 500,
        );
    }

    public function testExecutionRefundUsesTheNetBalanceAfterALargePartialRefund(): void
    {
        $this->mapped();
        $this->store->update(self::TX, [ 'payment_flow' => 'execution' ]);
        $before = $this->checkout(
            'PAUSED',
            398,
            800,
            'DELIVERED',
            [ 'PAYMENT_EXECUTION' ],
        );
        $after = $this->checkout(
            'REFUNDED',
            0,
            1198,
            'RETURNED',
            [ 'PAYMENT_EXECUTION' ],
        );
        $this->checkouts->expects(self::exactly(3))->method('get')->willReturnOnConsecutiveCalls(
            $before,
            $before,
            $after,
        );
        $this->executions->expects(self::once())->method('refund')->willReturnCallback(
            static function ($request): PaymentOperationResultDto {
                self::assertSame(398, $request->amount->amount);

                return new PaymentOperationResultDto(
                    'refund-test',
                    new MoneyDto(398, 'EUR'),
                    'REFUNDED',
                    null,
                );
            },
        );
        $service = $this->aftersales();
        $this->assertThrows(
            fn () => $service->execute(
                self::TX,
                'refund',
                Uuid::randomHex(),
                [],
                false,
                '',
                Context::createDefaultContext(),
                refundAmount: 399,
            ),
            \InvalidArgumentException::class,
        );
        self::assertSame('refunded_partially', $this->coreState());
        $service->execute(
            self::TX,
            'refund',
            Uuid::randomHex(),
            [],
            false,
            '',
            Context::createDefaultContext(),
            refundAmount: 398,
        );
        self::assertSame('refunded', $this->coreState());
    }
    public function testDiscountCartIsCapturedWithFullTypeAndNoSdkItems(): void
    {
        $this->mapped();
        $before = $this->discountCheckout('ORDERED');
        $after  = $this->discountCheckout('DELIVERED');
        $this->store->update(self::TX, [ 'snapshot' => CheckoutSnapshot::fromDto($before) ]);
        $this->checkouts->expects(self::exactly(2))->method('get')->willReturnOnConsecutiveCalls($before, $after);
        $this->orders->expects(self::once())->method('deliver')->willReturnCallback(
            static function ($request): DeliveryResultDto {
                self::assertSame(
                    \PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType::Full,
                    $request->type,
                );
                self::assertSame([], $request->items);
                $mapper = new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\OrderManagementSdkMapper(
                    new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper(),
                    new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentMethodSdkMapper(new \PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommonSdkMapper()),
                );
                $sdk = $mapper->mapDeliverRequest($request);
                self::assertSame('FULL', $sdk->getDeliverType()->value);
                self::assertNull($sdk->getDeliverItems());

                return new DeliveryResultDto(
                    'capture-test',
                    new MoneyDto(1198, 'EUR'),
                    'CAPTURED',
                    null,
                    [],
                );
            },
        );
        $operation = Uuid::randomHex();
        $this->aftersales()->execute(
            self::TX,
            'capture',
            $operation,
            [],
            false,
            '',
            Context::createDefaultContext(),
        );
        self::assertSame(
            'completed',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
        self::assertSame('paid', $this->coreState());
    }
    public function testDiscountCartCannotSendAPartialCapture(): void
    {
        $this->mapped();
        $before = $this->discountCheckout('ORDERED');
        $this->store->update(self::TX, [ 'snapshot' => CheckoutSnapshot::fromDto($before) ]);
        $this->checkouts->expects(self::once())->method('get')->willReturn($before);
        $this->orders->expects(self::never())->method('deliver');
        $this->assertThrows(
            fn () => $this->aftersales()->execute(
                self::TX,
                'capture',
                Uuid::randomHex(),
                [ self::ITEM => 1 ],
                false,
                '',
                Context::createDefaultContext(),
            ),
            \InvalidArgumentException::class,
        );
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM payone_commerce_platform_operation'),
        );
    }
    public function testQueueCompletesATimedOutPartialCaptureWithoutRecalculatingItsRequest(): void
    {
        $this->mapped();
        $operation = Uuid::randomHex();
        $partial   = $this->checkout(
            'CAPTURED',
            499,
            itemStatuses: [
                [ 'status' => 'ORDERED', 'quantity' => 1 ],
                [ 'status' => 'DELIVERED', 'quantity' => 1 ],
            ],
        );
        $this->checkouts->expects(self::exactly(2))->method('get')->willReturnOnConsecutiveCalls($this->checkout(), $partial);
        $this->orders->expects(self::once())->method('deliver')->willThrowException($this->timeout());
        $this->assertThrows(
            fn () => $this->aftersales()->execute(
                self::TX,
                'capture',
                $operation,
                [ self::ITEM => 1 ],
                false,
                'CONSUMER_REQUEST',
                Context::createDefaultContext(),
            ),
            PayoneCommunicationException::class,
        );
        $this->enqueue(
            $operation,
            'capture',
            [ self::ITEM => 1 ],
        );
        (new \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue(
            $this->queue,
            $this->operations,
            $this->aftersales(),
            $this->payments,
            new NullLogger(),
        ))->run();
        self::assertSame(
            'completed',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_aftersales_queue WHERE id = ?',
                [ $operation ],
            ),
        );
        self::assertSame(
            'completed',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
        self::assertSame('paid_partially', $this->coreState());
    }
    public function testQueueKeepsAnUnknownCapturePendingWithoutAnotherFinancialPost(): void
    {
        $this->mapped();
        $operation = Uuid::randomHex();
        $this->checkouts->expects(self::exactly(2))->method('get')->willReturn($this->checkout());
        $this->orders->expects(self::once())->method('deliver')->willThrowException($this->timeout());
        $this->assertThrows(
            fn () => $this->aftersales()->execute(
                self::TX,
                'capture',
                $operation,
                [ self::ITEM => 1 ],
                false,
                'CONSUMER_REQUEST',
                Context::createDefaultContext(),
            ),
            PayoneCommunicationException::class,
        );
        $this->enqueue(
            $operation,
            'capture',
            [ self::ITEM => 1 ],
        );
        (new \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue(
            $this->queue,
            $this->operations,
            $this->aftersales(),
            $this->payments,
            new NullLogger(),
        ))->run();
        self::assertSame(
            'pending',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_aftersales_queue WHERE id = ?',
                [ $operation ],
            ),
        );
        self::assertSame(
            1,
            (int) $this->db->fetchOne(
                'SELECT attempts FROM payone_commerce_platform_aftersales_queue WHERE id = ?',
                [ $operation ],
            ),
        );
        self::assertSame(
            'unknown',
            $this->db->fetchOne(
                'SELECT state FROM payone_commerce_platform_operation WHERE id = ?',
                [ $operation ],
            ),
        );
    }
    public function testALaterCancellationWaitsForADeferredCapture(): void
    {
        $this->mapped();
        $capture = Uuid::randomHex();
        $cancel  = Uuid::randomHex();
        // The goods were shipped, but the capture failed and waits for its retry.
        $this->enqueue($capture, 'capture', [ self::ITEM => 2 ]);
        $this->db->executeStatement(
            'UPDATE payone_commerce_platform_aftersales_queue SET attempts = 1, created_at = UTC_TIMESTAMP(3) - INTERVAL 5 MINUTE, next_attempt_at = UTC_TIMESTAMP(3) + INTERVAL 2 MINUTE WHERE id = ?',
            [ $capture ],
        );
        // Then the customer cancels the order. Run first, this would release the authorization.
        $this->enqueue($cancel, 'cancel', []);
        $this->checkouts->expects(self::never())->method('get');
        $this->orders->expects(self::never())->method('cancel');

        $this->aftersalesQueue()->run();

        self::assertSame('pending', $this->queueState($cancel));
        self::assertSame('pending', $this->queueState($capture));
    }

    public function testACancellationAfterAReviewedCaptureIsLeftToTheMerchantToo(): void
    {
        $this->mapped();
        $capture = Uuid::randomHex();
        $cancel  = Uuid::randomHex();
        $this->enqueue($capture, 'capture', [ self::ITEM => 2 ]);
        $this->db->executeStatement(
            "UPDATE payone_commerce_platform_aftersales_queue SET state = 'review', created_at = UTC_TIMESTAMP(3) - INTERVAL 5 MINUTE WHERE id = ?",
            [ $capture ],
        );
        $this->enqueue($cancel, 'cancel', []);
        $this->checkouts->expects(self::never())->method('get');
        $this->orders->expects(self::never())->method('cancel');

        $this->aftersalesQueue()->run();

        self::assertSame('review', $this->queueState($cancel));
    }

    public function testARefundWithNothingCapturedYetWaitsForAnEarlierCapture(): void
    {
        $this->mapped();
        $capture = Uuid::randomHex();
        $refund  = Uuid::randomHex();
        // Shipped, capture deferred, then returned: PAYONE has nothing delivered yet.
        $this->enqueue($capture, 'capture', [ self::ITEM => 1 ]);
        $this->db->executeStatement(
            'UPDATE payone_commerce_platform_aftersales_queue SET attempts = 1, created_at = UTC_TIMESTAMP(3) - INTERVAL 5 MINUTE, next_attempt_at = UTC_TIMESTAMP(3) + INTERVAL 2 MINUTE WHERE id = ?',
            [ $capture ],
        );
        $this->enqueue($refund, 'refund', [ self::ITEM => 1 ]);
        $this->checkouts->expects(self::atLeastOnce())->method('get')->willReturn($this->checkout());
        $this->orders->expects(self::never())->method('return');

        $this->aftersalesQueue()->run();

        // Not completed: the capture may still collect the money that then has to be refunded.
        self::assertSame('pending', $this->queueState($refund));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT attempts FROM payone_commerce_platform_aftersales_queue WHERE id = ?', [ $refund ]));

        $this->db->executeStatement(
            "UPDATE payone_commerce_platform_aftersales_queue SET state = 'review' WHERE id = ?",
            [ $capture ],
        );
        $this->db->executeStatement(
            'UPDATE payone_commerce_platform_aftersales_queue SET next_attempt_at = UTC_TIMESTAMP(3) WHERE id = ?',
            [ $refund ],
        );
        $this->aftersalesQueue()->run();

        self::assertSame('review', $this->queueState($refund));
    }

    public function testARefundWithoutAnEarlierCaptureCompletesWhenNothingIsDelivered(): void
    {
        $this->mapped();
        $refund = Uuid::randomHex();
        $this->enqueue($refund, 'refund', [ self::ITEM => 1 ]);
        $this->checkouts->expects(self::atLeastOnce())->method('get')->willReturn($this->checkout());

        $this->aftersalesQueue()->run();

        self::assertSame('completed', $this->queueState($refund));
    }

    private function aftersalesQueue(): \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue
    {
        return new \PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue(
            $this->queue,
            $this->operations,
            $this->aftersales(),
            $this->payments,
            new NullLogger(),
        );
    }

    private function queueState(string $id): string
    {
        return (string) $this->db->fetchOne(
            'SELECT state FROM payone_commerce_platform_aftersales_queue WHERE id = ?',
            [ $id ],
        );
    }
}
