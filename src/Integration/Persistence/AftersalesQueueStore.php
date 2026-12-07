<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Persistence;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @psalm-type QueueRecord = array{
 *     id: string,
 *     order_transaction_id: string,
 *     operation: string,
 *     selection: array<array-key, mixed>,
 *     state: string,
 *     attempts: int,
 *     next_attempt_at: string,
 *     created_at: string
 * }
 */
final readonly class AftersalesQueueStore
{
    private const OLDER_CAPTURE = "SELECT 1 FROM payone_commerce_platform_aftersales_queue o WHERE o.order_transaction_id = q.order_transaction_id AND o.operation = 'capture' AND (o.created_at < q.created_at OR (o.created_at = q.created_at AND o.id < q.id))";

    public function __construct(
        private Connection $connection,
        private JsonSerializer $json,
    ) {
    }

    /**
     * The queue id is deterministic; INSERT IGNORE is intentional idempotency protection.
     *
     * @param array<array-key, mixed> $selection
     */
    public function enqueue(string $id, string $transactionId, string $operation, array $selection): void
    {
        $now = TransactionStore::now();
        $this->connection->executeStatement(
            'INSERT IGNORE INTO payone_commerce_platform_aftersales_queue (id, order_transaction_id, operation, selection, next_attempt_at, created_at) VALUES (:id, :transaction, :operation, :selection, :now, :now)',
            [
                'id'          => $id,
                'transaction' => Uuid::fromHexToBytes($transactionId),
                'operation'   => $operation,
                'selection'   => $this->json->encode($selection),
                'now'         => $now,
            ],
        );
    }

    /**
     * A cancellation waits while an older capture of the same transaction is still pending. Otherwise it could
     * overtake a deferred capture and release the authorization of goods that were already shipped. Other jobs
     * are not held back: a refund, for example, is independent of a capture that can never succeed.
     *
     * @return list<QueueRecord>
     */
    public function due(int $limit = 5): array
    {
        return array_map(
            $this->decode(...),
            $this->connection->fetchAllAssociative(
                "SELECT q.* FROM payone_commerce_platform_aftersales_queue q WHERE q.state = 'pending' AND q.next_attempt_at <= UTC_TIMESTAMP(3) AND NOT (q.operation = 'cancel' AND EXISTS (" . self::OLDER_CAPTURE . " AND o.state = 'pending')) ORDER BY q.next_attempt_at LIMIT " . max(1, $limit),
            ),
        );
    }

    /**
     * The state of an older capture of the same transaction that is not finished: "review" before "pending".
     *
     * @return 'review'|'pending'|null
     */
    public function unfinishedCapture(string $id): string|null
    {
        /** @var mixed $state */
        $state = $this->connection->fetchOne(
            "SELECT o.state FROM payone_commerce_platform_aftersales_queue q JOIN payone_commerce_platform_aftersales_queue o ON o.order_transaction_id = q.order_transaction_id AND o.operation = 'capture' AND o.state IN ('pending', 'review') AND (o.created_at < q.created_at OR (o.created_at = q.created_at AND o.id < q.id)) WHERE q.id = :id ORDER BY o.state = 'review' DESC LIMIT 1",
            [ 'id' => $id ],
        );

        return 'review' === $state || 'pending' === $state ? $state : null;
    }

    /** @param array{state?: string, attempts?: int, next_attempt_at?: string} $values */
    public function update(string $id, array $values): void
    {
        if (array_diff(array_keys($values), [ 'state', 'attempts', 'next_attempt_at' ])) {
            throw new \InvalidArgumentException('Invalid aftersales queue field.');
        }

        $this->connection->update('payone_commerce_platform_aftersales_queue', $values, [ 'id' => $id ]);
    }

    /** @return list<array{id: string, operation: string, state: string, attempts: int, created_at: string}> */
    public function forTransaction(string $transactionId, int $limit = 20): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, operation, state, attempts, created_at FROM payone_commerce_platform_aftersales_queue WHERE order_transaction_id = :id ORDER BY created_at DESC LIMIT ' . max(1, $limit),
            [ 'id' => Uuid::fromHexToBytes($transactionId) ],
        );

        return array_map(
            static fn (array $row): array => [
                'id'         => (string) $row['id'],
                'operation'  => (string) $row['operation'],
                'state'      => (string) $row['state'],
                'attempts'   => (int) $row['attempts'],
                'created_at' => (string) $row['created_at'],
            ],
            $rows,
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return QueueRecord
     */
    private function decode(array $row): array
    {
        return [
            'id'                   => (string) $row['id'],
            'order_transaction_id' => Uuid::fromBytesToHex((string) $row['order_transaction_id']),
            'operation'            => (string) $row['operation'],
            'selection'            => $this->json->decodeArray((string) $row['selection'], 16),
            'state'                => (string) $row['state'],
            'attempts'             => (int) $row['attempts'],
            'next_attempt_at'      => (string) $row['next_attempt_at'],
            'created_at'           => (string) $row['created_at'],
        ];
    }
}
