<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Subscriber;

use PayoneCommercePlatform\Shopware6\Integration\Aftersales\DeliveryAftersalesResolver;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\AftersalesQueueStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Defaults;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
final readonly class AftersalesSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TransactionStore $transactions,
        private AftersalesQueueStore $queue,
        private DeliveryAftersalesResolver $deliveries,
        private PaymentSettings $settings,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [ StateMachineTransitionEvent::class => 'transition' ];
    }

    public function transition(StateMachineTransitionEvent $event): void
    {
        if ($event->getContext()->hasExtension('pcp_remote_sync')
            || Defaults::LIVE_VERSION !== $event->getContext()->getVersionId()) {
            return;
        }

        $operation = $this->resolveOperation($event);

        if (null === $operation) {
            return;
        }

        foreach ($this->transactions->forOrder($operation['orderId']) as $transaction) {
            if (!$this->isEligible($transaction)) {
                continue;
            }

            $queueId = substr(
                hash(
                    'sha256',
                    $transaction['order_transaction_id']
                    . ':' . $event->getEntityName()
                    . ':' . $event->getEntityId()
                    . ':' . $event->getToPlace()->getTechnicalName(),
                ),
                0,
                32,
            );
            $this->queue->enqueue(
                $queueId,
                $transaction['order_transaction_id'],
                $operation['action'],
                $operation['selection'],
            );
        }
    }

    /** @return array{orderId: string, action: string, selection: array<string, int>}|null */
    private function resolveOperation(StateMachineTransitionEvent $event): array|null
    {
        $targetState = $event->getToPlace()->getTechnicalName();

        if ('order' === $event->getEntityName() && 'cancelled' === $targetState) {
            return [
                'orderId'   => $event->getEntityId(),
                'action'    => 'cancel',
                'selection' => [],
            ];
        }

        if ('order_delivery' !== $event->getEntityName()
            || !in_array($targetState, [ 'shipped', 'returned' ], true)) {
            return null;
        }

        $delivery = $this->deliveries->resolve(
            $event->getEntityId(),
            $targetState,
            $event->getContext(),
        );

        if (null === $delivery) {
            return null;
        }

        return [
            'orderId'   => $delivery['orderId'],
            'action'    => 'shipped' === $targetState ? 'capture' : 'refund',
            'selection' => $delivery['selection'],
        ];
    }

    /** @param TransactionRecord $transaction */
    private function isEligible(array $transaction): bool
    {
        return !in_array($transaction['state'], [ 'new', 'failed', 'rejected', 'cancelled' ], true)
            && null !== $transaction['checkout_id']
            && false !== $this->settings->value('automaticAftersales', $transaction['sales_channel_id']);
    }
}
