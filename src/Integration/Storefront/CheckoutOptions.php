<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Storefront;

use PayoneCommercePlatform\Shopware6\Integration\Payment\MinorUnits;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerLocator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Options of the storefront payment script: the general checkout data plus what the payment handler of the
 * selected provider adds (see AbstractPcpPaymentHandler::storefrontOptions()).
 */
final readonly class CheckoutOptions
{
    public function __construct(
        private PaymentSettings $settings,
        private StorefrontGuard $guard,
        private JsonSerializer $json,
        private PaymentHandlerLocator $handlers,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function build(
        Request $request,
        SalesChannelContext $context,
        float $amount,
        OrderEntity|null $order = null,
    ): array|null {
        $method  = $context->getPaymentMethod();
        $handler = $this->handlers->forTechnicalName($method->getTechnicalName());

        if (null === $handler) {
            return null;
        }

        if ($order && !$order->getCurrency()) {
            throw new \RuntimeException('The original order currency must be loaded.');
        }
        $profile = $this->settings->profile(
            $method->getId(),
            $context->getSalesChannelId(),
            $context->getContext(),
        );
        $environment = $this->settings->environment($context->getSalesChannelId());
        $this->settings->credentials($profile, $environment);
        $options = [
            'method'      => $profile->getTechnicalName(),
            'csrf'        => $this->guard->token(
                $request,
                $context->getSalesChannelId(),
                $method->getId(),
            ),
            'mode'        => $environment->value,
            'amount'      => MinorUnits::fromFloat($amount),
            'currency'    => ($order?->getCurrency() ?? $context->getCurrency())->getIsoCode(),
            'locale'      => str_replace(
                '-',
                '_',
                $context->getLanguageInfo()->localeCode,
            ),
            'merchantId'  => $profile->getMerchantId(),
            'countryCode' => $order?->getBillingAddress()?->getCountry()?->getIso()
                ?? $context->getCustomer()?->getActiveBillingAddress()?->getCountry()?->getIso() ?? 'DE',
            'email'       => $context->getCustomer()?->getEmail(),
            'orderId'     => $order?->getId(),
            'extra'       => [],
        ];
        // Only public presentation/SDK values, never API credentials: everything here is sent to the browser.
        $options               = array_replace($options, $handler->storefrontOptions($profile));
        $options['serialized'] = $this->json->encode($options);
        // Template names are for Twig only and stay out of the serialized browser options.
        $options['formTemplates']  = $handler->storefrontFormTemplates();
        $options['submitTemplate'] = $handler->storefrontSubmitTemplate();
        $options['submitOptions']  = $this->json->encode($handler->storefrontSubmitOptions(
            $profile,
            $environment,
            (string) $options['currency'],
        ));

        return $options;
    }
}
