<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationRefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\CreatePaymentInformationRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\GetPaymentInformationRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\RefundPaymentInformationRequest;

interface PaymentInformationGatewayInterface
{
    public function create(CreatePaymentInformationRequest $request): PaymentInformationResultDto;

    public function get(GetPaymentInformationRequest $request): PaymentInformationResultDto;

    public function refund(RefundPaymentInformationRequest $request): PaymentInformationRefundResultDto;
}
