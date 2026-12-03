<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\BankAccountDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\FinancingPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplAvailability;
use PayoneCommercePlatform\Shopware6\Provider\Payone\BnplInputValidator;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Shopware\Core\Checkout\Order\OrderEntity;

final class PayoneSecuredDirectDebitPaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 3392;

    public function __construct(
        PaymentHandlerServices $services,
        private readonly PaymentInputValidator $inputValidator,
        private readonly BnplInputValidator $bnplValidator,
        private readonly BnplAvailability $availability,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function assertAvailableFor(OrderEntity $order, PaymentProfileConfigStruct $profile): void
    {
        if (!$this->availability->allowsOrder($order, false)) {
            throw new PaymentInputException('Secured payment is not available for the addresses or currency of this order.');
        }
    }

    #[\Override]
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
        if (!$this->inputValidator->validIban($input['iban'] ?? '')) {
            throw new PaymentInputException('Invalid IBAN.');
        }

        $this->inputValidator->required($input, 'accountHolder', 50);

        if ('1' !== ($input['mandateAccepted'] ?? '')) {
            throw new PaymentInputException('Mandate consent is required.');
        }

        $this->bnplValidator->validate($input, $profile->requireExtraConfig(BnplExtraConfig::class));
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $this->validateInput($context->input, $context->profile);

        return new FinancingPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            AuthorizationMode::PreAuthorization === $context->authorizationMode(),
            new BankAccountDto(
                $this->inputValidator->normalizeIban($context->input['iban']),
                $context->input['accountHolder'],
            ),
            $context->customerDevice(),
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
            '@PayoneCommercePlatform/storefront/component/payment/provider/payone/sepa-mandate.html.twig',
            '@PayoneCommercePlatform/storefront/component/payment/provider/payone/bnpl.html.twig',
        ];
    }

    #[\Override]
    protected function inputFields(): array
    {
        return [ 'iban', 'accountHolder', 'mandateAccepted', ...BnplInputValidator::INPUT_FIELDS ];
    }
}
