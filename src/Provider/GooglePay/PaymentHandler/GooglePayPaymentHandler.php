<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\GooglePay\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\MobilePaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\GooglePay\Struct\GooglePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;

final class GooglePayPaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 320;

    public function __construct(
        PaymentHandlerServices $services,
        private readonly PaymentInputValidator $inputValidator,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
        $this->inputValidator->required($input, 'walletToken', 32768);
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $this->validateInput($context->input, $context->profile);

        return new MobilePaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            $context->authorizationMode(),
            base64_encode($context->input['walletToken']),
            customerDevice: $context->customerDevice(),
            returnUrl: $context->returnUrl,
        );
    }

    #[\Override]
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        $config = $profile->requireExtraConfig(GooglePayExtraConfig::class);

        return [
            'extra' => [
                'merchantId'   => $config->merchantId,
                'merchantName' => $config->merchantName,
                'buttonColor'  => $config->buttonColor,
                'buttonType'   => $config->buttonType,
            ],
        ];
    }

    #[\Override]
    public function storefrontSubmitTemplate(): string
    {
        return '@PayoneCommercePlatform/storefront/component/payment/provider/google-pay/button.html.twig';
    }

    #[\Override]
    protected function inputFields(): array
    {
        return [ 'walletToken' ];
    }
}
