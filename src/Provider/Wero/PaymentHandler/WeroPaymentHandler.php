<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\WeroPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;
use PayoneCommercePlatform\Shopware6\Provider\Wero\WeroAvailability;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Shopware\Core\Checkout\Order\OrderEntity;

final class WeroPaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 900;

    public function __construct(
        PaymentHandlerServices $services,
        private readonly WeroAvailability $availability,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function assertAvailableFor(OrderEntity $order, PaymentProfileConfigStruct $profile): void
    {
        if (!$this->availability->allows(
            $profile->requireExtraConfig(WeroExtraConfig::class),
            $order->getBillingAddress()?->getCountry()?->getIso() ?? '',
            $order->getCurrency()?->getIsoCode() ?? '',
        )) {
            throw new PaymentInputException('Wero is not available for the country or currency of this order.');
        }
    }

    /**
     * PAYONE only supports Wero as a direct sale, so the profile's authorization method does not apply.
     */
    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        return new WeroPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            $context->returnUrl,
            $context->customerDevice(),
        );
    }
}
