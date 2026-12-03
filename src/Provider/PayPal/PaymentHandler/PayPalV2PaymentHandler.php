<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PayPalPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;

final class PayPalV2PaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 840;

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        return new PayPalPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            $context->authorizationMode(),
            $context->returnUrl,
            customerDevice: $context->customerDevice(),
        );
    }
}
