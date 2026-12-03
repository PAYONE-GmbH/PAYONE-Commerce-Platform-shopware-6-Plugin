<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Subscriber;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\AppleMerchantValidator;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayBrowserSupport;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentMethod\ApplePayPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use Shopware\Core\Checkout\Gateway\Command\Event\CheckoutGatewayCommandsCollectedEvent;
use Shopware\Core\Checkout\Gateway\Command\RemovePaymentMethodCommand;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Account\Order\AccountEditOrderPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hides Apple Pay on the confirm and order edit pages when the browser cannot offer it or no merchant certificate
 * is set up, like the PayonePayment plugin. Runs before CheckoutSubscriber, so a hidden Apple Pay gets no
 * payment form either. Without a certificate the checkout gateway removes it as well, so Store API clients, which
 * do not load these pages, cannot select it on order placement or payment change.
 */
final readonly class ApplePayAvailabilitySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private PaymentProfileResolver $profiles,
        private AppleMerchantValidator $merchantValidator,
        private ApplePayBrowserSupport $browserSupport,
    ) {
    }

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutConfirmPageLoadedEvent::class        => [ 'filter', 10 ],
            AccountEditOrderPageLoadedEvent::class       => [ 'filter', 10 ],
            CheckoutGatewayCommandsCollectedEvent::class => 'filterGateway',
        ];
    }

    public function filter(CheckoutConfirmPageLoadedEvent|AccountEditOrderPageLoadedEvent $event): void
    {
        $page = $event->getPage();

        if (!$page->getPaymentMethods()->has(ApplePayPaymentMethod::UUID)) {
            return;
        }
        $userAgent = $event->getRequest()->headers->get('User-Agent');

        if ($this->browserSupport->supports($userAgent) && $this->isConfigured($event->getSalesChannelContext())) {
            return;
        }

        $paymentMethods = clone $page->getPaymentMethods();
        $paymentMethods->remove(ApplePayPaymentMethod::UUID);
        $page->setPaymentMethods($paymentMethods);
    }

    public function filterGateway(CheckoutGatewayCommandsCollectedEvent $event): void
    {
        // The browser is unknown here; only the merchant setup can be checked.
        if (!$this->isConfigured($event->getSalesChannelContext())) {
            $event->getCommands()->add(new RemovePaymentMethodCommand(ApplePayPaymentMethod::TECHNICAL_NAME));
        }
    }

    private function isConfigured(SalesChannelContext $context): bool
    {
        $profile = $this->profiles->resolveProfile(
            ApplePayPaymentMethod::UUID,
            $context->getSalesChannelId(),
            $context->getContext(),
        );
        $config = $this->profiles->resolveEffectiveConfig(
            ApplePayPaymentMethod::UUID,
            $context->getSalesChannelId(),
            $context->getContext(),
        )?->getExtraConfig();

        return null !== $profile && $config instanceof ApplePayExtraConfig
            && $this->merchantValidator->isConfigured($config, $profile->getId());
    }
}
