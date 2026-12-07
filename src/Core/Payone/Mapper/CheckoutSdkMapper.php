<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\CheckoutReferences;
use PayoneCommercePlatform\Sdk\Models\CompleteOrderRequest;
use PayoneCommercePlatform\Sdk\Models\CreateCheckoutRequest as SdkCreateCheckoutRequest;
use PayoneCommercePlatform\Sdk\Models\OrderRequest;
use PayoneCommercePlatform\Sdk\Models\OrderType;
use PayoneCommercePlatform\Sdk\Models\PatchCheckoutRequest;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartInput;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartPatch;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutInputDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneMappingException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CompleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CreateCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\UpdateCheckoutRequest;

final readonly class CheckoutSdkMapper
{
    public function __construct(
        private CommonSdkMapper $commonMapper,
        private PaymentMethodSdkMapper $paymentMethodMapper,
    ) {
    }

    public function mapCreateRequest(CreateCheckoutRequest $request): SdkCreateCheckoutRequest
    {
        return $this->mapInput($request->checkout);
    }

    public function mapInput(CheckoutInputDto $request): SdkCreateCheckoutRequest
    {
        $orderRequest = null;
        if (!$request->autoExecuteOrder && (null !== $request->paymentMethod || null !== $request->orderReference)) {
            throw new PayoneMappingException(
                'paymentMethod and orderReference are only supported when autoExecuteOrder is enabled.',
            );
        }

        if ($request->autoExecuteOrder) {
            if (null === $request->paymentMethod || null === $request->orderReference) {
                throw new PayoneMappingException(
                    'autoExecuteOrder requires both paymentMethod and orderReference.',
                );
            }
            if ([] === $request->lineItems) {
                throw new PayoneMappingException(
                    'autoExecuteOrder requires shopping-cart items to keep the checkout in the Order Management flow.',
                );
            }

            $orderRequest = new OrderRequest(
                orderReferences: $this->commonMapper->mapReference($request->orderReference),
                orderType: OrderType::FULL,
                paymentMethodSpecificInput: $this->paymentMethodMapper->map($request->paymentMethod),
            );
        }

        $lineItems = [];
        foreach ($request->lineItems as $item) {
            $lineItems[] = $this->commonMapper->mapLineItem($item);
        }

        return new SdkCreateCheckoutRequest(
            references: new CheckoutReferences($request->merchantReference, $request->merchantShopReference),
            amountOfMoney: $this->commonMapper->mapMoney($request->amount),
            shipping: $this->commonMapper->mapShipping($request->shippingAddress),
            shoppingCart: [] === $lineItems ? null : new ShoppingCartInput($lineItems),
            orderRequest: $orderRequest,
            creationDateTime: null === $request->createdAt ? null : \DateTime::createFromImmutable($request->createdAt),
            autoExecuteOrder: $request->autoExecuteOrder,
        );
    }

    public function mapUpdateRequest(UpdateCheckoutRequest $request): PatchCheckoutRequest
    {
        $lineItems = [];
        foreach ($request->lineItems as $item) {
            $lineItems[] = $this->commonMapper->mapLineItemPatch($item);
        }

        return new PatchCheckoutRequest(
            amountOfMoney: $this->commonMapper->mapMoney($request->amount),
            references: null === $request->merchantReference && null === $request->merchantShopReference
                ? null
                : new CheckoutReferences($request->merchantReference, $request->merchantShopReference),
            shipping: $this->commonMapper->mapShipping($request->shippingAddress),
            shoppingCart: [] === $lineItems ? null : new ShoppingCartPatch($lineItems),
            paymentMethodSpecificInput: null === $request->paymentMethod
                ? null
                : $this->paymentMethodMapper->map($request->paymentMethod),
            paymentReferences: null === $request->paymentReference
                ? null
                : $this->commonMapper->mapReference($request->paymentReference),
        );
    }

    public function mapCompleteRequest(CompleteCheckoutRequest $request): CompleteOrderRequest
    {
        return new CompleteOrderRequest($this->paymentMethodMapper->mapComplete($request->paymentMethod));
    }
}
