<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 * @psalm-import-type Snapshot from CheckoutSnapshot
 * @psalm-import-type SnapshotItem from CheckoutSnapshot
 */
final readonly class PickupStateSynchronizer
{
    public function __construct(
        private EntityRepository $deliveries,
        private PaymentSettings $settings,
        private StateMachineRegistry $states,
    ) {
    }

    /**
     * @param TransactionRecord $record
     * @param Snapshot $snapshot
     */
    public function apply(array $record, array $snapshot, Context $context): void
    {
        $pickupMethods = $this->settings->value('pickupShippingMethodIds', $record['sales_channel_id']);

        if (!is_array($pickupMethods) || [] === $pickupMethods) {
            return;
        }

        /** @var array<string, SnapshotItem> $items */
        $items = [];

        foreach ($snapshot['items'] ?? [] as $item) {
            $items[$item['id']] = $item;
        }

        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $record['order_id']))
            ->addAssociation('positions')
            ->addAssociation('stateMachineState');

        foreach ($this->deliveries->search($criteria, $context)->getEntities() as $delivery) {
            if (!$delivery instanceof OrderDeliveryEntity
                || !in_array($delivery->getShippingMethodId(), $pickupMethods, true)) {
                continue;
            }

            $target  = $this->targetState($delivery, $items);
            $current = $delivery->getStateMachineState()?->getTechnicalName();

            if (null === $current || null === $target || !$this->shouldTransition($current, $target)) {
                continue;
            }

            $this->transition($delivery->getId(), $current, $target, $context);
        }
    }

    /**
     * @param array<string, SnapshotItem> $items
     */
    private function targetState(OrderDeliveryEntity $delivery, array $items): string|null
    {
        $positions = $delivery->getPositions();

        if (null === $positions || 0 === $positions->count()) {
            return null;
        }

        $fullyProcessed = true;
        $someProcessed  = false;
        $fullyReturned  = true;
        $someReturned   = false;

        foreach ($positions as $position) {
            $lineItemId = $position->getOrderLineItemId();
            $item       = $items[$lineItemId] ?? null;
            $delivered  = 0;
            $returned   = 0;

            if (null !== $item) {
                foreach ($item['statuses'] as $status) {
                    if ('DELIVERED' === $status['status']) {
                        $delivered += $status['quantity'] ?? 0;
                    }

                    if ('RETURNED' === $status['status']) {
                        $returned += $status['quantity'] ?? 0;
                    }
                }
            }

            $quantity       = $position->getQuantity();
            $fullyProcessed = $fullyProcessed && $delivered + $returned >= $quantity;
            $fullyReturned  = $fullyReturned && $returned >= $quantity;
            $someProcessed  = $someProcessed || $delivered + $returned > 0;
            $someReturned   = $someReturned || $returned > 0;
        }

        if ($fullyReturned) {
            return 'returned';
        }

        if ($someReturned) {
            return 'returned_partially';
        }

        if ($fullyProcessed) {
            return 'shipped';
        }

        return $someProcessed ? 'shipped_partially' : null;
    }

    private function shouldTransition(string $current, string $target): bool
    {
        if ($target === $current || in_array($current, [ 'returned', 'cancelled' ], true)) {
            return false;
        }

        return 'returned_partially' !== $current
            || !in_array($target, [ 'shipped', 'shipped_partially' ], true);
    }

    private function transition(string $deliveryId, string $current, string $target, Context $context): void
    {
        $syncContext = clone $context;
        $syncContext->addExtension('pcp_remote_sync', new ArrayStruct());

        if (in_array($target, [ 'returned', 'returned_partially' ], true)
            && !in_array($current, [ 'shipped', 'shipped_partially', 'returned_partially' ], true)) {
            $this->states->transition(
                new Transition('order_delivery', $deliveryId, 'ship', 'stateId'),
                $syncContext,
            );
        }

        $action = match ($target) {
            'shipped'            => 'ship',
            'shipped_partially'  => 'ship_partially',
            'returned'           => 'return',
            'returned_partially' => 'return_partially',
            default              => throw new \LogicException('Unsupported delivery target state.'),
        };
        $this->states->transition(
            new Transition('order_delivery', $deliveryId, $action, 'stateId'),
            $syncContext,
        );
    }
}
