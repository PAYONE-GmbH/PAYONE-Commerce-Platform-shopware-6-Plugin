<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\AmountOfMoney;
use PayoneCommercePlatform\Sdk\Models\PaymentChannel as SdkPaymentChannel;
use PayoneCommercePlatform\Sdk\Models\PaymentInformationRefundRequest as SdkPaymentInformationRefundRequest;
use PayoneCommercePlatform\Sdk\Models\PaymentInformationRequest as SdkPaymentInformationRequest;
use PayoneCommercePlatform\Sdk\Models\PaymentReferences;
use PayoneCommercePlatform\Sdk\Models\PaymentType as SdkPaymentType;
use PayoneCommercePlatform\Sdk\Models\PositiveAmountOfMoney;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\CreatePaymentInformationRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\RefundPaymentInformationRequest;

final readonly class PaymentInformationSdkMapper
{
    public function mapCreateRequest(CreatePaymentInformationRequest $request): SdkPaymentInformationRequest
    {
        return new SdkPaymentInformationRequest(
            amountOfMoney: new AmountOfMoney($request->amount->amount, $request->amount->currencyCode),
            type: SdkPaymentType::from($request->type->value),
            paymentChannel: SdkPaymentChannel::from($request->paymentChannel->value),
            paymentProductId: $request->paymentProductId,
            merchantReference: $request->merchantReference,
        );
    }

    public function mapRefundRequest(RefundPaymentInformationRequest $request): SdkPaymentInformationRefundRequest
    {
        return new SdkPaymentInformationRefundRequest(
            amountOfMoney: new PositiveAmountOfMoney($request->amount->amount, $request->amount->currencyCode),
            references: null === $request->reference
                ? null
                : new PaymentReferences($request->reference->merchantReference),
            accountHolder: $request->accountHolder,
        );
    }
}
