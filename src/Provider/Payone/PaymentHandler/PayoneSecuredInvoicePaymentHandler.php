<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\FinancingPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplInputValidator;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Shopware\Core\Checkout\Order\OrderEntity;

final class PayoneSecuredInvoicePaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 3390;

    public function __construct(
        PaymentHandlerServices $services,
        private readonly BnplInputValidator $bnplValidator,
        private readonly BnplAvailability $availability,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function assertAvailableFor(OrderEntity $order, PaymentProfileConfigStruct $profile): void
    {
        if (!$this->availability->allowsOrder($order, true)) {
            throw new PaymentInputException('Secured payment is not available for the addresses or currency of this order.');
        }
    }

    #[\Override]
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
        $this->bnplValidator->validate($input, $profile->requireExtraConfig(BnplExtraConfig::class));
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $this->validateInput($context->input, $context->profile);

        return new FinancingPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            AuthorizationMode::PreAuthorization === $context->authorizationMode(),
            customerDevice: $context->customerDevice(),
        );
    }

    #[\Override]
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        return $this->bnplValidator->storefrontOptions($profile->requireExtraConfig(BnplExtraConfig::class));
    }

    #[\Override]
    public function storefrontFormTemplates(): array
    {
        return [
            '@PayoneCommercePlatform/storefront/component/payment/provider/payone/bnpl.html.twig',
        ];
    }

    #[\Override]
    protected function inputFields(): array
    {
        return BnplInputValidator::INPUT_FIELDS;
    }
}
