<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\CartItemData;
use PayoneCommercePlatform\Sdk\Models\CreatePaymentIntentRequest as SdkCreatePaymentIntentRequest;
use PayoneCommercePlatform\Sdk\Models\PaymentMethodSpecificInputForIntent;
use PayoneCommercePlatform\Sdk\Models\PaymentReferencesForPaymentIntent;
use PayoneCommercePlatform\Sdk\Models\RedirectionData;
use PayoneCommercePlatform\Sdk\Models\RedirectPaymentMethodSpecificInputForIntent;
use PayoneCommercePlatform\Sdk\Models\RedirectPaymentProduct840SpecificInputData;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartData;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent\CreatePaymentIntentRequest;

final readonly class PaymentIntentSdkMapper
{
    public function __construct(
        private CommonSdkMapper $commonMapper,
    ) {
    }

    public function mapCreateRequest(CreatePaymentIntentRequest $request): SdkCreatePaymentIntentRequest
    {
        $lineItems = [];
        foreach ($request->lineItems as $item) {
            $input       = $this->commonMapper->mapLineItem($item);
            $lineItems[] = new CartItemData($input->getInvoiceData(), $input->getOrderLineDetails());
        }

        $redirectInput = null;
        if (null !== $request->requiresApproval
            || null !== $request->paymentProductId
            || null !== $request->addressSelectionAtPayPal
            || null !== $request->javaScriptSdkFlow
            || null !== $request->returnUrl
        ) {
            $redirectInput = new RedirectPaymentMethodSpecificInputForIntent(
                requiresApproval: $request->requiresApproval,
                paymentProductId: $request->paymentProductId,
                paymentProduct840SpecificInput: null === $request->addressSelectionAtPayPal
                    && null === $request->javaScriptSdkFlow
                    ? null
                    : new RedirectPaymentProduct840SpecificInputData(
                        $request->addressSelectionAtPayPal,
                        $request->javaScriptSdkFlow,
                    ),
                redirectionData: null === $request->returnUrl ? null : new RedirectionData($request->returnUrl),
            );
        }

        return new SdkCreatePaymentIntentRequest(
            amountOfMoney: $this->commonMapper->mapMoney($request->amount),
            references: new PaymentReferencesForPaymentIntent($request->reference->merchantReference),
            shoppingCart: [] === $lineItems ? null : new ShoppingCartData($lineItems),
            paymentMethodSpecificInput: null === $redirectInput
                ? null
                : new PaymentMethodSpecificInputForIntent($redirectInput),
        );
    }
}
