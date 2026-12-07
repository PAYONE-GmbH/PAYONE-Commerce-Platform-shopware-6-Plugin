<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\BankAccountDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\SepaDirectDebitPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\DebitExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;

final class PayoneDebitPaymentHandler extends AbstractPcpPaymentHandler
{
    public const PAYMENT_PRODUCT_ID = 771;

    public function __construct(
        PaymentHandlerServices $services,
        private readonly PaymentInputValidator $inputValidator,
    ) {
        parent::__construct($services);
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

        $creditorId = $profile->requireExtraConfig(DebitExtraConfig::class)->creditorId;

        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{3}[A-Z0-9]{1,28}\z/', $creditorId)) {
            throw new \InvalidArgumentException('SEPA creditor ID is missing or invalid.');
        }
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $this->validateInput($context->input, $context->profile);

        return new SepaDirectDebitPaymentMethodDto(
            self::PAYMENT_PRODUCT_ID,
            bankAccount: new BankAccountDto(
                $this->inputValidator->normalizeIban($context->input['iban']),
                $context->input['accountHolder'],
            ),
            uniqueMandateReference: $context->reference,
            dateOfSignature: gmdate('Ymd'),
            creditorId: $context->extraConfig(DebitExtraConfig::class)->creditorId,
            customerDevice: $context->customerDevice(),
        );
    }

    #[\Override]
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        return [ 'extra' => [ 'creditorId' => $profile->requireExtraConfig(DebitExtraConfig::class)->creditorId ] ];
    }

    #[\Override]
    public function storefrontFormTemplates(): array
    {
        return [
            '@PayoneCommercePlatform/storefront/component/payment/provider/payone/sepa-mandate.html.twig',
        ];
    }

    #[\Override]
    protected function inputFields(): array
    {
        return [ 'iban', 'accountHolder', 'mandateAccepted' ];
    }
}
