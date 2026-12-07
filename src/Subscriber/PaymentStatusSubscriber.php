<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Subscriber;

use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\RouterInterface;

final readonly class PaymentStatusSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TransactionStore $store,
        private RouterInterface $router,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [ CheckoutFinishPageLoadedEvent::class => 'finish' ];
    }

    public function finish(CheckoutFinishPageLoadedEvent $event): void
    {
        $record = $this->store->forOrder($event->getPage()->getOrder()->getId())[0] ?? null;

        if (null === $record) {
            return;
        }
        $event->getPage()->addExtension(
            'pcpStatus',
            new ArrayStruct(
                [
                    'state' => $record['state'],
                    'url'   => $this->router->generate('frontend.pcp.status', [ 'transactionId' => $record['order_transaction_id'] ]),
                ],
            ),
        );
    }
}
