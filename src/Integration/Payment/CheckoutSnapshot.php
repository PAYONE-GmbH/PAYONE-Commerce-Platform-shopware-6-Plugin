<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;

/**
 * @psalm-type Amounts = array{open?: int|null, collected?: int|null, cancelled?: int|null, refunded?: int|null, chargeback?: int|null}
 * @psalm-type ItemStatus = array{status: string|null, quantity: int|null}
 * @psalm-type PaymentEvent = array{type: string|null, status: string|null, amount: int|null, created: string|null}
 * @psalm-type SnapshotItem = array{id: string, remoteId: string|null, label: string|null, quantity: int, unitPrice: int, statuses: list<ItemStatus>, type: string|null}
 * @psalm-type RequestedItem = array{id: string, productNumber: string|null, label: string|null, unitPrice: int, quantity: int, type: string}
 * @psalm-type Snapshot = array{
 *     checkoutId?: string|null, commerceCaseId?: string|null, amount?: int|null, currency?: string|null,
 *     checkoutStatus?: string|null, paymentStatus?: string|null, status?: string|null, executionId?: string|null,
 *     paymentId?: string|null, amounts?: Amounts, allowedActions?: list<string>, items?: list<SnapshotItem>,
 *     requestedItems?: list<RequestedItem>, needsRefresh?: bool, syncedAt?: string|null, payPalOrderId?: string|null
 * }
 */
final class CheckoutSnapshot
{
    /** @return Snapshot */
    public static function fromDto(CheckoutResultDto $checkout): array
    {
        $events      = [];
        $executionId = $checkout->paymentResult?->paymentExecutionId;
        $paymentId   = $checkout->paymentResult?->paymentId;

        foreach ($checkout->paymentExecutions as $execution) {
            $executionId = $execution->paymentExecutionId ?? $executionId;
            $paymentId   = $execution->paymentId ?? $paymentId;

            foreach ($execution->events as $event) {
                $events[] = [
                    'type'    => $event->type,
                    'status'  => $event->paymentStatus,
                    'amount'  => $event->amount?->amount,
                    'created' => $event->createdAt?->format(DATE_ATOM),
                ];
            }
        }
        usort(
            $events,
            /**
             * @param PaymentEvent $a
             * @param PaymentEvent $b
             */
            static fn (array $a, array $b): int => strcmp($a['created'] ?? '', $b['created'] ?? ''),
        );
        $last = [] === $events ? null : $events[array_key_last($events)]['status'];

        return [
            'checkoutId'     => $checkout->checkoutId,
            'commerceCaseId' => $checkout->commerceCaseId,
            'amount'         => $checkout->amount?->amount,
            'currency'       => $checkout->amount?->currencyCode,
            'checkoutStatus' => $checkout->checkoutStatus,
            'paymentStatus'  => $checkout->paymentStatus,
            'status'         => $checkout->paymentResult?->status ?? $last,
            'executionId'    => $executionId,
            'paymentId'      => $paymentId,
            'amounts'        => null === $checkout->amountSummary ? [] : [
                'open'       => $checkout->amountSummary->open,
                'collected'  => $checkout->amountSummary->collected,
                'cancelled'  => $checkout->amountSummary->cancelled,
                'refunded'   => $checkout->amountSummary->refunded,
                'chargeback' => $checkout->amountSummary->chargeback,
            ],
            'allowedActions' => $checkout->allowedPaymentActions,
            'items'          => array_map(
                static fn (LineItemResultDto $item): array => [
                    'id'        => $item->localId ?? throw new \UnexpectedValueException('Missing Shopware line item binding.'),
                    'remoteId'  => $item->payoneItemId,
                    'label'     => $item->label,
                    'quantity'  => $item->quantity,
                    'unitPrice' => $item->unitPrice,
                    'statuses'  => $item->statuses,
                    'type'      => $item->type?->value,
                ],
                $checkout->lineItems,
            ),
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return Snapshot
     */
    public static function fromArray(array $data): array
    {
        $snapshot = [];

        foreach ([
            'checkoutId',
            'commerceCaseId',
            'currency',
            'checkoutStatus',
            'paymentStatus',
            'status',
            'executionId',
            'paymentId',
            'syncedAt',
            'payPalOrderId',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $snapshot[$key] = ArrayData::nullableString($data, $key);
            }
        }

        if (array_key_exists('amount', $data)) {
            $snapshot['amount'] = ArrayData::nullableInteger($data, 'amount');
        }

        if (isset($data['amounts'])) {
            $amounts             = ArrayData::array($data, 'amounts');
            $snapshot['amounts'] = [];

            foreach ([
                'open',
                'collected',
                'cancelled',
                'refunded',
                'chargeback',
            ] as $key) {
                if (array_key_exists($key, $amounts)) {
                    $value = ArrayData::nullableInteger($amounts, $key);

                    if (null !== $value && $value < 0) {
                        throw new \InvalidArgumentException('Negative checkout summary.');
                    }
                    $snapshot['amounts'][$key] = $value;
                }
            }
        }

        if (isset($data['allowedActions'])) {
            $snapshot['allowedActions'] = ArrayData::strings($data, 'allowedActions');
        }

        if (isset($data['items'])) {
            $snapshot['items'] = [];

            /** @var mixed $item */
            foreach (ArrayData::array($data, 'items') as $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Invalid checkout item.');
                }
                $statuses = [];

                /** @var mixed $status */
                foreach (ArrayData::array($item, 'statuses') as $status) {
                    if (!is_array($status)) {
                        throw new \InvalidArgumentException('Invalid checkout item status.');
                    }
                    $statuses[] = [
                        'status'   => ArrayData::nullableString($status, 'status'),
                        'quantity' => ArrayData::nullableInteger($status, 'quantity'),
                    ];
                }
                $snapshot['items'][] = [
                    'id'        => ArrayData::string($item, 'id'),
                    'remoteId'  => ArrayData::nullableString($item, 'remoteId'),
                    'label'     => ArrayData::nullableString($item, 'label'),
                    'quantity'  => ArrayData::integer($item, 'quantity'),
                    'unitPrice' => ArrayData::integer($item, 'unitPrice'),
                    'statuses'  => $statuses,
                    'type'      => ArrayData::nullableString($item, 'type'),
                ];
            }
        }

        if (isset($data['requestedItems'])) {
            $snapshot['requestedItems'] = [];

            /** @var mixed $item */
            foreach (ArrayData::array($data, 'requestedItems') as $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Invalid requested checkout item.');
                }
                $snapshot['requestedItems'][] = [
                    'id'            => ArrayData::string($item, 'id'),
                    'productNumber' => ArrayData::nullableString($item, 'productNumber'),
                    'label'         => ArrayData::nullableString($item, 'label'),
                    'unitPrice'     => ArrayData::integer($item, 'unitPrice'),
                    'quantity'      => ArrayData::integer($item, 'quantity'),
                    'type'          => ArrayData::string($item, 'type'),
                ];
            }
        }

        if (isset($data['needsRefresh'])) {
            if (!is_bool($data['needsRefresh'])) {
                throw new \InvalidArgumentException('Invalid checkout refresh marker.');
            }
            $snapshot['needsRefresh'] = $data['needsRefresh'];
        }

        return $snapshot;
    }

    /**
     * @param Snapshot $snapshot
     * @return 'chargeback'|'refunded'|'refunded_partially'|'authorized'|'paid_partially'|'paid'|'cancelled'|'failed'|'pending'
     */
    public static function state(array $snapshot, int $amount): string
    {
        $summary = $snapshot['amounts'] ?? [];
        $status  = $snapshot['status'] ?? '';

        if (($summary['chargeback'] ?? 0) > 0 || 'CHARGEBACKED' === $status) {
            return 'chargeback';
        }

        // PCP collectedAmount is the remaining balance after refunds, not the original capture.
        if (($summary['refunded'] ?? 0) > 0) {
            return isset($summary['collected'], $summary['open']) && 0 === $summary['collected']
                && 0 === $summary['open'] ? 'refunded' : 'refunded_partially';
        }

        if ('REFUNDED' === $status && !isset($summary['collected'])) {
            return 'refunded';
        }

        if ('PENDING_CAPTURE' === $status) {
            return 'authorized';
        }
        $collected = $summary['collected'] ?? 0;

        if ($collected > 0) {
            return $collected < $amount ? 'paid_partially' : 'paid';
        }

        if (in_array(
            $status,
            [ 'CANCELLED', 'REVERSED' ],
            true,
        )
            // Without the guard an empty summary of a 0 € order counts as fully cancelled.
            || ($amount > 0 && ($summary['cancelled'] ?? 0) >= $amount)) {
            return 'cancelled';
        }

        if ('REJECTED' === $status) {
            return 'failed';
        }

        if ('PAUSED' === $status && ($summary['collected'] ?? 0) <= 0) {
            return 'authorized';
        }

        if ('CAPTURED' === $status && !isset($summary['collected'])) {
            return 'paid';
        }

        return 'pending';
    }
}
