<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Persistence;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\OperationPlan;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @psalm-type OperationRecord = array{
 *     id: string,
 *     order_transaction_id: string,
 *     operation: string,
 *     request_hash: string,
 *     request: array<array-key, mixed>,
 *     before_snapshot: array<array-key, mixed>,
 *     state: string,
 *     created_at: string,
 *     updated_at: string
 * }
 */
final readonly class OperationStore
{
    public function __construct(
        private Connection $connection,
        private JsonSerializer $json,
    ) {
    }

    /** @return OperationRecord|null */
    public function get(string $id): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM payone_commerce_platform_operation WHERE id = :id',
            [ 'id' => $id ],
        );

        if (false === $row) {
            return null;
        }

        return $this->decode($row);
    }

    public function hasPending(string $transactionId): bool
    {
        return false !== $this->connection->fetchOne(
            "SELECT id FROM payone_commerce_platform_operation WHERE order_transaction_id = :id AND state IN ('started', 'accepted', 'unknown') LIMIT 1",
            [ 'id' => Uuid::fromHexToBytes($transactionId) ],
        );
    }

    /**
     * Idempotency intentionally uses a direct insert against the unique operation id.
     *
     * @param array<array-key, mixed> $request
     * @param array<array-key, mixed> $beforeSnapshot
     */
    public function create(
        string $id,
        string $transactionId,
        string $operation,
        string $requestHash,
        array $request,
        array $beforeSnapshot,
        string $state = 'started',
    ): void {
        $now = TransactionStore::now();
        $this->connection->insert(
            'payone_commerce_platform_operation',
            [
                'id'                   => $id,
                'order_transaction_id' => Uuid::fromHexToBytes($transactionId),
                'operation'            => $operation,
                'request_hash'         => $requestHash,
                'request'              => $this->json->encode($request),
                'before_snapshot'      => $this->json->encode($beforeSnapshot),
                'state'                => $state,
                'created_at'           => $now,
                'updated_at'           => $now,
            ],
        );
    }

    public function updateState(string $id, string $state): void
    {
        $this->connection->update(
            'payone_commerce_platform_operation',
            [
                'state'      => $state,
                'updated_at' => TransactionStore::now(),
            ],
            [ 'id' => $id ],
        );
    }

    /** @return list<OperationRecord> */
    public function pendingForTransaction(string $transactionId): array
    {
        return array_map(
            $this->decode(...),
            $this->connection->fetchAllAssociative(
                "SELECT * FROM payone_commerce_platform_operation WHERE order_transaction_id = :id AND state IN ('started', 'accepted', 'unknown')",
                [ 'id' => Uuid::fromHexToBytes($transactionId) ],
            ),
        );
    }

    /** @return list<array{id: string, operation: string, state: string, created_at: string, updated_at: string}> */
    public function forTransaction(string $transactionId, int $limit = 50): array
    {
        /** @var list<array{id: string, operation: string, state: string, created_at: string, updated_at: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, operation, state, created_at, updated_at FROM payone_commerce_platform_operation WHERE order_transaction_id = :id ORDER BY created_at DESC LIMIT ' . max(1, $limit),
            [ 'id' => Uuid::fromHexToBytes($transactionId) ],
        );

        return $rows;
    }

    /**
     * Refunded quantity per Shopware line item over all refunds that were not rejected. Amount-based Payment
     * Execution refunds do not change the PCP item statuses, so this is the only record of them.
     *
     * @return array<string, int>
     */
    public function refundedQuantities(string $transactionId): array
    {
        /** @var list<string> $rows */
        $rows = $this->connection->fetchFirstColumn(
            "SELECT request FROM payone_commerce_platform_operation WHERE order_transaction_id = :id AND operation = 'refund' AND state <> 'rejected'",
            [ 'id' => Uuid::fromHexToBytes($transactionId) ],
        );
        $quantities = [];

        foreach ($rows as $request) {
            $plan = OperationPlan::fromArray($this->json->decodeArray($request, 32));

            foreach ($plan['items'] ?? [] as $id => $quantity) {
                $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;
            }
        }

        return $quantities;
    }

    /**
     * @param array<string, mixed> $row
     * @return OperationRecord
     */
    private function decode(array $row): array
    {
        return [
            'id'                   => (string) $row['id'],
            'order_transaction_id' => Uuid::fromBytesToHex((string) $row['order_transaction_id']),
            'operation'            => (string) $row['operation'],
            'request_hash'         => (string) $row['request_hash'],
            'request'              => $this->json->decodeArray((string) $row['request'], 32),
            'before_snapshot'      => $this->json->decodeArray((string) $row['before_snapshot'], 32),
            'state'                => (string) $row['state'],
            'created_at'           => (string) $row['created_at'],
            'updated_at'           => (string) $row['updated_at'],
        ];
    }
}
