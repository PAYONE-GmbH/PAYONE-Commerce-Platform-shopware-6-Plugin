<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\OperationStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 * @psalm-import-type Snapshot from CheckoutSnapshot
 */
final readonly class OperationReconciler
{
    public function __construct(
        private OperationStore $operations,
    ) {
    }

    /**
     * @param TransactionRecord $record
     * @param Snapshot $snapshot
     */
    public function apply(array $record, array $snapshot): void
    {
        foreach ($this->operations->pendingForTransaction($record['order_transaction_id']) as $operation) {
            $request   = OperationPlan::fromArray($operation['request']);
            $before    = CheckoutSnapshot::fromArray($operation['before_snapshot']);
            $confirmed = $this->isConfirmed($operation['operation'], $request, $before, $snapshot);

            if ($confirmed) {
                $this->operations->updateState($operation['id'], 'completed');
            }
        }
    }

    /**
     * @param array{items?: array<string, int>, refundAmount?: int} $request
     * @param Snapshot $before
     * @param Snapshot $after
     */
    private function isConfirmed(string $action, array $request, array $before, array $after): bool
    {
        if ('pause' === $action) {
            return 'PAUSED' === ($after['status'] ?? '');
        }

        if (isset($request['refundAmount'])) {
            return ($after['amounts']['refunded'] ?? 0) - ($before['amounts']['refunded'] ?? 0) >= $request['refundAmount'];
        }

        $status = match ($action) {
            'capture' => 'DELIVERED',
            'refund'  => 'RETURNED',
            'cancel'  => 'CANCELLED',
            default   => throw new \UnexpectedValueException('Invalid stored aftersales operation.'),
        };
        $beforeCounts = $this->counts($before, $status);
        $afterCounts  = $this->counts($after, $status);
        $confirmed    = [] !== ($request['items'] ?? []);

        foreach ($request['items'] ?? [] as $id => $quantity) {
            $confirmed = $confirmed && ($afterCounts[$id] ?? 0) - ($beforeCounts[$id] ?? 0) >= $quantity;
        }

        return $confirmed;
    }

    /**
     * @param Snapshot $snapshot
     * @return array<string, int>
     */
    private function counts(array $snapshot, string $state): array
    {
        $counts = [];

        foreach ($snapshot['items'] ?? [] as $item) {
            foreach ($item['statuses'] ?? [] as $status) {
                if ($state === $status['status']) {
                    $counts[$item['id']] = ($counts[$item['id']] ?? 0) + ($status['quantity'] ?? 0);
                }
            }
        }

        return $counts;
    }
}
