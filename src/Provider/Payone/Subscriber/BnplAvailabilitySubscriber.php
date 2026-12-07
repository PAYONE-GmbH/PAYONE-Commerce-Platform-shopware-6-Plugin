<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\Subscriber;

use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod\PayoneSecuredDirectDebitPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentMethod\PayoneSecuredInvoicePaymentMethod;
use Shopware\Core\Checkout\Gateway\Command\Event\CheckoutGatewayCommandsCollectedEvent;
use Shopware\Core\Checkout\Gateway\Command\RemovePaymentMethodCommand;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hides the secured (BNPL) payment methods where PAYONE does not accept them. Like for Wero, the checkout gateway
 * also runs when the order is placed and when the payment method of an existing order is changed.
 */
final readonly class BnplAvailabilitySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private BnplAvailability $availability,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [ CheckoutGatewayCommandsCollectedEvent::class => 'filter' ];
    }

    public function filter(CheckoutGatewayCommandsCollectedEvent $event): void
    {
        $context  = $event->getSalesChannelContext();
        $customer = $context->getCustomer();
        $billing  = $customer?->getActiveBillingAddress();
        $shipping = $customer?->getActiveShippingAddress();
        $currency = $context->getCurrency()->getIsoCode();

        // PAYONE accepts business customers only for the secured invoice.
        foreach ([
            PayoneSecuredInvoicePaymentMethod::TECHNICAL_NAME     => true,
            PayoneSecuredDirectDebitPaymentMethod::TECHNICAL_NAME => false,
        ] as $technicalName => $businessCustomersAllowed) {
            if (!$this->availability->allows($billing, $shipping, $currency, $businessCustomersAllowed)) {
                $event->getCommands()->add(new RemovePaymentMethodCommand($technicalName));
            }
        }
    }
}
