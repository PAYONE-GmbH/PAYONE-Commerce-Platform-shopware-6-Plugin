<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;

final readonly class DeliveryAftersalesResolver
{
    public function __construct(
        private EntityRepository $deliveries,
    ) {
    }

    /** @return array{orderId: string, selection: array<string, int>}|null */
    public function resolve(string $deliveryId, string $targetState, Context $context): array|null
    {
        $criteria = (new Criteria([ $deliveryId ]))
            ->addAssociation('positions')
            ->addAssociation('stateMachineState');
        $delivery = $this->deliveries->search($criteria, $context)->first();

        if (!$delivery instanceof OrderDeliveryEntity) {
            return null;
        }

        $selection = [];

        foreach ($delivery->getPositions() ?? [] as $position) {
            $lineItemId = $position->getOrderLineItemId();

            if ('' !== $lineItemId) {
                $selection[$lineItemId] = $position->getQuantity();
            }
        }

        if ($this->allDeliveriesHaveState($delivery->getOrderId(), $targetState, $context)) {
            $selection = [];
        }

        return [
            'orderId'   => $delivery->getOrderId(),
            'selection' => $selection,
        ];
    }

    private function allDeliveriesHaveState(string $orderId, string $targetState, Context $context): bool
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $orderId))
            ->addAssociation('stateMachineState');
        $deliveries = $this->deliveries->search($criteria, $context)->getEntities();

        foreach ($deliveries as $delivery) {
            if (!$delivery instanceof OrderDeliveryEntity
                || $targetState !== $delivery->getStateMachineState()?->getTechnicalName()) {
                return false;
            }
        }

        return 0 < $deliveries->count();
    }
}
