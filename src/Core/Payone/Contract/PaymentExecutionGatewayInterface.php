<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\PaymentExecutionResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\FundSplitResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PausePaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PaymentOperationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CancelPaymentExecutionRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CapturePaymentExecutionRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CompletePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CreateFundSplitRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CreatePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\PausePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\RefreshPaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\RefundPaymentExecutionRequest;

interface PaymentExecutionGatewayInterface
{
    public function create(CreatePaymentRequest $request): PaymentResultDto;

    public function cancel(CancelPaymentExecutionRequest $request): PaymentOperationResultDto;

    public function capture(CapturePaymentExecutionRequest $request): PaymentOperationResultDto;

    public function complete(CompletePaymentRequest $request): PaymentResultDto;

    public function refund(RefundPaymentExecutionRequest $request): PaymentOperationResultDto;

    public function pause(PausePaymentRequest $request): PausePaymentResultDto;

    public function refresh(RefreshPaymentRequest $request): PaymentExecutionResultDto;

    public function createFundSplit(CreateFundSplitRequest $request): FundSplitResultDto;
}
