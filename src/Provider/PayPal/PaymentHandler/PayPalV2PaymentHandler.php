<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PayPalPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\PayPalSdkSettings;
use PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct\PayPalV2ExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;

final class PayPalV2PaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 840;

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $config = $context->extraConfig(PayPalV2ExtraConfig::class);

        return new PayPalPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            $context->authorizationMode(),
            $context->returnUrl,
            addressSelectionAtPayPal: $config->addressSelectionAtPayPal,
            javaScriptSdkFlow: PayPalSdkSettings::usesSdkFlow($config, $context->environment ?? Environment::Live),
            customerDevice: $context->customerDevice(),
        );
    }

    #[\Override]
    public function approvesInStorefront(PaymentMethodDto $method): bool
    {
        return $method instanceof PayPalPaymentMethodDto && $method->javaScriptSdkFlow;
    }

    /**
     * In the JavaScript SDK flow the PayPal button replaces the order submit button.
     */
    #[\Override]
    public function storefrontSubmitTemplate(): string
    {
        return '@PayoneCommercePlatform/storefront/component/payment/provider/paypal/button.html.twig';
    }

    #[\Override]
    public function storefrontSubmitOptions(
        PaymentProfileConfigStruct $profile,
        Environment $environment,
        string $currency,
    ): array {
        $config = $profile->requireExtraConfig(PayPalV2ExtraConfig::class);

        if (!PayPalSdkSettings::usesSdkFlow($config, $environment)) {
            return [];
        }
        $mode = in_array($profile->getAuthorizationMethod(), [ 'sale', 'authorization' ], true)
            ? AuthorizationMode::Sale
            : AuthorizationMode::PreAuthorization;

        return [ 'sdkUrl' => PayPalSdkSettings::sdkUrl($config, $environment, $currency, $mode) ];
    }
}
