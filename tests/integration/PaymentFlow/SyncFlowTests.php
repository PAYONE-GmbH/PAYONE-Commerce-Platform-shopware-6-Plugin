<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Integration\PaymentFlow;

use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConflictException;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue;
use PayoneCommercePlatform\Shopware6\ScheduledTask\SyncPaymentsTaskHandler;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

trait SyncFlowTests
{
    public function testPayoneConflictIsRetriedWithBackoffInsteadOfEveryMinute(): void
    {
        $this->dueForSync(0);
        $this->checkouts->method('get')->willThrowException(
            new PayoneConflictException('Conflict', 409, '/checkouts', 'GET'),
        );

        $this->syncHandler()->run();

        $record = $this->store->get(self::TX);
        self::assertSame(1, $record['sync_attempts']);
        self::assertGreaterThan(gmdate('Y-m-d H:i:s', time() + 30), $record['next_sync_at']);
    }

    public function testFailedSyncKeepsASyncThatWasScheduledMeanwhile(): void
    {
        $this->dueForSync(0);
        $this->checkouts->method('get')->willReturnCallback(function (): never {
            // A webhook arrives while PAYONE's GET fails and asks for an immediate sync.
            $this->db->executeStatement(
                'UPDATE payone_commerce_platform_transaction SET next_sync_at = UTC_TIMESTAMP(3) + INTERVAL 1 SECOND WHERE order_transaction_id = ?',
                [ Uuid::fromHexToBytes(self::TX) ],
            );

            throw $this->timeout();
        });

        $this->syncHandler()->run();

        $record = $this->store->get(self::TX);
        self::assertSame(0, $record['sync_attempts']);
        self::assertLessThan(gmdate('Y-m-d H:i:s', time() + 30), $record['next_sync_at']);
    }

    public function testSyncStopsAfterTheLastAttempt(): void
    {
        $this->dueForSync(47);
        $this->checkouts->method('get')->willThrowException($this->timeout());

        $this->syncHandler()->run();

        $record = $this->store->get(self::TX);
        self::assertSame(48, $record['sync_attempts']);
        self::assertNull($record['next_sync_at']);
    }

    private function dueForSync(int $attempts): void
    {
        $this->mapped();
        $this->db->executeStatement(
            'UPDATE payone_commerce_platform_transaction SET next_sync_at = UTC_TIMESTAMP(3) - INTERVAL 1 MINUTE, sync_attempts = ? WHERE order_transaction_id = ?',
            [ $attempts, Uuid::fromHexToBytes(self::TX) ],
        );
    }

    private function syncHandler(): SyncPaymentsTaskHandler
    {
        return new SyncPaymentsTaskHandler(
            $this->createMock(EntityRepository::class),
            new NullLogger(),
            $this->store,
            $this->payments,
            new AftersalesQueue($this->queue, $this->operations, $this->aftersales(), $this->payments, new NullLogger()),
        );
    }
}
