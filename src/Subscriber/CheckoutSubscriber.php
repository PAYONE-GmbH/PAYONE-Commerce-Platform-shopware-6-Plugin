<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Subscriber;

use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;
use PayoneCommercePlatform\Shopware6\Integration\Storefront\CheckoutOptions;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Event\RouteRequest\OrderRouteRequestEvent;
use Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class CheckoutSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CheckoutOptions $options,
        private LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutConfirmPageLoadedEvent::class  => 'confirm',
            AccountEditOrderPageLoadedEvent::class => 'edit',
            OrderRouteRequestEvent::class          => 'orderCriteria',
        ];
    }

    public function orderCriteria(OrderRouteRequestEvent $event): void
    {
        if (str_starts_with($event->getSalesChannelContext()->getPaymentMethod()->getTechnicalName(), 'pcp_')) {
            $event->getCriteria()->addAssociation('currency');
        }
    }

    public function confirm(CheckoutConfirmPageLoadedEvent $event): void
    {
        $this->attach($event, $event->getPage()->getCart()->getPrice()->getTotalPrice());
    }

    public function edit(AccountEditOrderPageLoadedEvent $event): void
    {
        $this->attach(
            $event,
            $event->getPage()->getOrder()->getAmountTotal(),
            $event->getPage()->getOrder(),
        );
    }

    private function attach(
        CheckoutConfirmPageLoadedEvent|AccountEditOrderPageLoadedEvent $event,
        float $amount,
        OrderEntity|null $order = null,
    ): void {
        // The context keeps the previously selected method even when the page does not offer it, e.g. on the
        // order edit page after a failed payment (only "after order" methods are listed there).
        if (!$event->getPage()->getPaymentMethods()->has($event->getSalesChannelContext()->getPaymentMethod()->getId())) {
            return;
        }

        try {
            $options = $this->options->build(
                $event->getRequest(),
                $event->getSalesChannelContext(),
                $amount,
                $order,
            );

            if (null !== $options) {
                $event->getPage()->addExtension('pcp', new ArrayStruct($options, 'pcp_checkout'));
            }
        } catch (PayoneConfigurationException $error) {
            $this->logger->warning(
                'PAYONE checkout payment method is not fully configured.',
                [
                    'type'              => 'configuration',
                    'sales_channel_id'  => $event->getSalesChannelContext()->getSalesChannelId(),
                    'payment_method_id' => $event->getSalesChannelContext()->getPaymentMethod()->getId(),
                    'exception_class'   => $error::class,
                    'exception_message' => $error->getMessage(),
                ],
            );
            $event->getPage()->addExtension(
                'pcp',
                new ArrayStruct(
                    [
                        'unavailable'        => true,
                        'unavailableSnippet' => 'payone-commerce-platform.paymentConfigurationUnavailable',
                    ],
                    'pcp_checkout',
                ),
            );
        } catch (\Throwable $error) {
            $this->logger->warning(
                'PAYONE checkout payment method is unavailable.',
                [
                    'type'              => 'configuration',
                    'sales_channel_id'  => $event->getSalesChannelContext()->getSalesChannelId(),
                    'payment_method_id' => $event->getSalesChannelContext()->getPaymentMethod()->getId(),
                    'exception_class'   => $error::class,
                    'exception_message' => $error->getMessage(),
                ],
            );
            $event->getPage()->addExtension('pcp', new ArrayStruct([ 'unavailable' => true ], 'pcp_checkout'));
        }
    }
}
