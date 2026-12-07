<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\CancellationReason as SdkCancellationReason;
use PayoneCommercePlatform\Sdk\Models\CancelPaymentRequest as SdkCancelPaymentRequest;
use PayoneCommercePlatform\Sdk\Models\CapturePaymentRequest as SdkCapturePaymentRequest;
use PayoneCommercePlatform\Sdk\Models\CartItemInput;
use PayoneCommercePlatform\Sdk\Models\CompleteFinancingPaymentMethodSpecificInput;
use PayoneCommercePlatform\Sdk\Models\CompletePaymentRequest as SdkCompletePaymentRequest;
use PayoneCommercePlatform\Sdk\Models\CompleteRedirectPaymentMethodSpecificInput;
use PayoneCommercePlatform\Sdk\Models\DeliveryInformation;
use PayoneCommercePlatform\Sdk\Models\FundDistribution;
use PayoneCommercePlatform\Sdk\Models\FundDistributionType as SdkFundDistributionType;
use PayoneCommercePlatform\Sdk\Models\FundSplit;
use PayoneCommercePlatform\Sdk\Models\FundSplitRequest as SdkFundSplitRequest;
use PayoneCommercePlatform\Sdk\Models\Order;
use PayoneCommercePlatform\Sdk\Models\PausePaymentRequest as SdkPausePaymentRequest;
use PayoneCommercePlatform\Sdk\Models\PaymentExecutionRequest as SdkPaymentExecutionRequest;
use PayoneCommercePlatform\Sdk\Models\PaymentExecutionSpecificInput;
use PayoneCommercePlatform\Sdk\Models\PaymentReferences;
use PayoneCommercePlatform\Sdk\Models\PaymentReferencesForRefund;
use PayoneCommercePlatform\Sdk\Models\PositiveAmountOfMoney;
use PayoneCommercePlatform\Sdk\Models\RefreshPaymentRequest as SdkRefreshPaymentRequest;
use PayoneCommercePlatform\Sdk\Models\RefreshType as SdkRefreshType;
use PayoneCommercePlatform\Sdk\Models\RefundRequest as SdkRefundRequest;
use PayoneCommercePlatform\Sdk\Models\ReturnInformation;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartInput;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\InstallmentCompletionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\PayPalCompletionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneMappingException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CancelPaymentExecutionRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CapturePaymentExecutionRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CompletePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CreateFundSplitRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\CreatePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\PausePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\RefreshPaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\RefundPaymentExecutionRequest;

final readonly class PaymentExecutionSdkMapper
{
    public function __construct(
        private CommonSdkMapper $commonMapper,
        private PaymentMethodSdkMapper $paymentMethodMapper,
    ) {
    }

    public function mapCreateRequest(CreatePaymentRequest $request): SdkPaymentExecutionRequest
    {
        $items = $this->mapLineItems($request->lineItems);

        return new SdkPaymentExecutionRequest(
            paymentMethodSpecificInput: null === $request->paymentMethod
                ? null
                : $this->paymentMethodMapper->map($request->paymentMethod),
            paymentExecutionSpecificInput: new PaymentExecutionSpecificInput(
                paymentReferences: $this->commonMapper->mapReference($request->paymentReference),
                amountOfMoney: $this->commonMapper->mapMoney($request->amount),
                shoppingCart: [] === $items ? null : new ShoppingCartInput($items),
                fundSplit: $this->mapOptionalFundSplit($request->fundSplit),
            ),
        );
    }

    public function mapCancelRequest(CancelPaymentExecutionRequest $request): SdkCancelPaymentRequest
    {
        return new SdkCancelPaymentRequest(
            cancellationReason: null === $request->cancellationReason
                ? null
                : SdkCancellationReason::from($request->cancellationReason->value),
            amount: $request->amount,
            fundSplit: $this->mapOptionalFundSplit($request->fundSplit),
        );
    }

    public function mapCaptureRequest(CapturePaymentExecutionRequest $request): SdkCapturePaymentRequest
    {
        $deliveryItems = $this->mapLineItems($request->deliveryItems);

        return new SdkCapturePaymentRequest(
            amount: $request->amount,
            isFinal: $request->isFinal,
            cancellationReason: null === $request->cancellationReason
                ? null
                : SdkCancellationReason::from($request->cancellationReason->value),
            references: null === $request->reference
                ? null
                : new PaymentReferences($request->reference->merchantReference),
            delivery: [] === $deliveryItems ? null : new DeliveryInformation($deliveryItems),
            fundSplit: $this->mapOptionalFundSplit($request->fundSplit),
        );
    }

    public function mapCompleteRequest(CompletePaymentRequest $request): SdkCompletePaymentRequest
    {
        $financing = null;
        $redirect  = null;

        if (null !== $request->paymentMethod) {
            $paymentMethod = $this->paymentMethodMapper->mapComplete($request->paymentMethod);

            if ($request->paymentMethod instanceof InstallmentCompletionDto) {
                $financing = new CompleteFinancingPaymentMethodSpecificInput(
                    paymentProductId: 3391,
                    requiresApproval: $request->requiresApproval,
                    paymentProduct3391SpecificInput: $paymentMethod->getPaymentProduct3391SpecificInput(),
                );
            } elseif ($request->paymentMethod instanceof PayPalCompletionDto) {
                $redirect = new CompleteRedirectPaymentMethodSpecificInput(
                    paymentProductId: 840,
                    paymentProduct840SpecificInput: $paymentMethod->getPaymentProduct840SpecificInput(),
                );
            } else {
                throw new PayoneMappingException(\sprintf(
                    'Unsupported payment completion DTO "%s".',
                    $request->paymentMethod::class,
                ));
            }
        }

        return new SdkCompletePaymentRequest(
            financingPaymentMethodSpecificInput: $financing,
            redirectPaymentMethodSpecificInput: $redirect,
            order: $this->mapOrder($request),
            device: $this->commonMapper->mapCustomerDevice($request->device),
        );
    }

    public function mapRefundRequest(RefundPaymentExecutionRequest $request): SdkRefundRequest
    {
        $returnItems = $this->mapLineItems($request->returnItems);

        return new SdkRefundRequest(
            amountOfMoney: null === $request->amount
                ? null
                : new PositiveAmountOfMoney($request->amount->amount, $request->amount->currencyCode),
            references: null === $request->reference
                ? null
                : new PaymentReferencesForRefund(
                    $request->reference->merchantReference,
                    $request->reference->captureReference,
                ),
            return: null === $request->returnReason && [] === $returnItems
                ? null
                : new ReturnInformation($request->returnReason, [] === $returnItems ? null : $returnItems),
            fundSplit: $this->mapOptionalFundSplit($request->fundSplit),
        );
    }

    public function mapPauseRequest(PausePaymentRequest $request): SdkPausePaymentRequest
    {
        return new SdkPausePaymentRequest();
    }

    public function mapRefreshRequest(RefreshPaymentRequest $request): SdkRefreshPaymentRequest
    {
        return new SdkRefreshPaymentRequest(SdkRefreshType::from($request->type->value));
    }

    public function mapFundSplitRequest(CreateFundSplitRequest $request): SdkFundSplitRequest
    {
        return new SdkFundSplitRequest($this->mapFundSplit($request->fundSplit));
    }

    private function mapOrder(CompletePaymentRequest $request): Order|null
    {
        $hasOrderData = null !== $request->orderAmount
            || null !== $request->customer
            || null !== $request->shippingAddress
            || [] !== $request->lineItems;

        if (null === $request->orderReference) {
            if ($hasOrderData) {
                throw new PayoneMappingException('Complete payment order data requires an order reference.');
            }

            return null;
        }

        $items = $this->mapLineItems($request->lineItems);

        return new Order(
            references: $this->commonMapper->mapReference($request->orderReference),
            amountOfMoney: $this->commonMapper->mapMoney($request->orderAmount),
            customer: $this->commonMapper->mapCustomer($request->customer),
            shipping: $this->commonMapper->mapShipping($request->shippingAddress),
            shoppingCart: [] === $items ? null : new ShoppingCartInput($items),
        );
    }

    private function mapOptionalFundSplit(FundSplitDto|null $fundSplit): FundSplit|null
    {
        return null === $fundSplit ? null : $this->mapFundSplit($fundSplit);
    }

    private function mapFundSplit(FundSplitDto $fundSplit): FundSplit
    {
        $distributions = [];
        foreach ($fundSplit->fundDistributions as $distribution) {
            $distributions[] = new FundDistribution(
                accountId: $distribution->accountId,
                amount: $distribution->amount,
                type: SdkFundDistributionType::from($distribution->type->value),
                id: $distribution->id,
                description: $distribution->description,
                merchantReference: $distribution->merchantReference,
                merchantParameters: $distribution->merchantParameters,
            );
        }

        return new FundSplit(
            id: $fundSplit->id,
            paymentEventId: $fundSplit->paymentEventId,
            fundDistributions: [] === $distributions ? null : $distributions,
        );
    }

    /**
     * @param list<LineItemDto> $items
     * @return list<CartItemInput>
     */
    private function mapLineItems(array $items): array
    {
        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = $this->commonMapper->mapLineItem($item);
        }

        return $mapped;
    }
}
