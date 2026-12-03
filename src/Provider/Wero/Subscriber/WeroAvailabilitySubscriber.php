<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero\Subscriber;

use PayoneCommercePlatform\Shopware6\Provider\Wero\PaymentMethod\WeroPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;
use PayoneCommercePlatform\Shopware6\Provider\Wero\WeroAvailability;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use Shopware\Core\Checkout\Gateway\Command\Event\CheckoutGatewayCommandsCollectedEvent;
use Shopware\Core\Checkout\Gateway\Command\RemovePaymentMethodCommand;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hides Wero where PAYONE does not accept it. The checkout gateway also runs when the order is placed and when
 * the payment method of an existing order is changed, so a Wero selection made earlier is blocked there too.
 */
final readonly class WeroAvailabilitySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private PaymentProfileResolver $profiles,
        private WeroAvailability $availability,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [ CheckoutGatewayCommandsCollectedEvent::class => 'filter' ];
    }

    public function filter(CheckoutGatewayCommandsCollectedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $config  = $this->profiles->resolveEffectiveConfig(
            WeroPaymentMethod::UUID,
            $context->getSalesChannelId(),
            $context->getContext(),
        )?->getExtraConfig();

        if (!$config instanceof WeroExtraConfig) {
            return;
        }
        $country = $context->getCustomer()?->getActiveBillingAddress()?->getCountry()?->getIso();

        if (!$this->availability->allows($config, $country, $context->getCurrency()->getIsoCode())) {
            $event->getCommands()->add(new RemovePaymentMethodCommand(WeroPaymentMethod::TECHNICAL_NAME));
        }
    }
}
