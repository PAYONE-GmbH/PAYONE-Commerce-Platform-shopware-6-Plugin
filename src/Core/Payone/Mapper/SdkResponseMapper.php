<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\AmountOfMoney;
use PayoneCommercePlatform\Sdk\Models\AuthenticationToken;
use PayoneCommercePlatform\Sdk\Models\CancelPaymentResponse;
use PayoneCommercePlatform\Sdk\Models\CancelResponse;
use PayoneCommercePlatform\Sdk\Models\CapturePaymentResponse;
use PayoneCommercePlatform\Sdk\Models\CheckoutResponse;
use PayoneCommercePlatform\Sdk\Models\CheckoutsResponse;
use PayoneCommercePlatform\Sdk\Models\CommerceCaseResponse;
use PayoneCommercePlatform\Sdk\Models\CompletePaymentResponse;
use PayoneCommercePlatform\Sdk\Models\CreateCheckoutResponse;
use PayoneCommercePlatform\Sdk\Models\CreateCommerceCaseResponse;
use PayoneCommercePlatform\Sdk\Models\CreatePaymentIntentResponse;
use PayoneCommercePlatform\Sdk\Models\CreatePaymentResponse;
use PayoneCommercePlatform\Sdk\Models\Customer;
use PayoneCommercePlatform\Sdk\Models\DeliverResponse;
use PayoneCommercePlatform\Sdk\Models\FundSplit;
use PayoneCommercePlatform\Sdk\Models\FundSplitResponse;
use PayoneCommercePlatform\Sdk\Models\MerchantAction;
use PayoneCommercePlatform\Sdk\Models\OrderResponse;
use PayoneCommercePlatform\Sdk\Models\PausePaymentResponse;
use PayoneCommercePlatform\Sdk\Models\PaymentEvent;
use PayoneCommercePlatform\Sdk\Models\PaymentExecution;
use PayoneCommercePlatform\Sdk\Models\PaymentInformationRefundResponse;
use PayoneCommercePlatform\Sdk\Models\PaymentInformationResponse;
use PayoneCommercePlatform\Sdk\Models\PaymentIntentResponse;
use PayoneCommercePlatform\Sdk\Models\PaymentResponse;
use PayoneCommercePlatform\Sdk\Models\PaymentStatusOutput;
use PayoneCommercePlatform\Sdk\Models\RefundPaymentResponse;
use PayoneCommercePlatform\Sdk\Models\ReturnResponse;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartData;
use PayoneCommercePlatform\Sdk\Models\ShoppingCartResult;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Authentication\AuthenticationTokenResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\AmountSummaryDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\PaymentExecutionResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundDistributionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MerchantActionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentEventDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentStatusDetailsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\CancellationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\OrderResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\RefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\FundSplitResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PausePaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PaymentOperationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\CardPaymentDetailsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationRefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentIntent\PaymentIntentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\FundDistributionType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;

final readonly class SdkResponseMapper
{
    /** @param list<LineItemDto> $sourceLineItems */
    public function mapCommerceCase(
        CreateCommerceCaseResponse|CommerceCaseResponse $response,
        array $sourceLineItems = [],
    ): CommerceCaseResultDto {
        $checkouts = [];

        if ($response instanceof CreateCommerceCaseResponse) {
            $checkout = $response->getCheckout();

            if (null !== $checkout) {
                $checkouts[] = $this->mapCheckout(
                    $checkout,
                    $response->getCommerceCaseId(),
                    $sourceLineItems,
                );
            }
        } else {
            foreach ($response->getCheckouts() ?? [] as $checkout) {
                $checkouts[] = $this->mapCheckout($checkout, $response->getCommerceCaseId());
            }
        }

        return new CommerceCaseResultDto(
            $response->getCommerceCaseId(),
            $response->getMerchantReference(),
            $this->mapCustomer($response->getCustomer()),
            $checkouts,
            $this->mapDate($response->getCreationDateTime()),
        );
    }

    /** @param list<CommerceCaseResponse> $responses */
    public function mapCommerceCaseCollection(array $responses): CommerceCaseCollectionDto
    {
        $items = [];

        foreach ($responses as $response) {
            $items[] = $this->mapCommerceCase($response);
        }

        return new CommerceCaseCollectionDto($items);
    }

    /** @param list<LineItemDto> $sourceLineItems */
    public function mapCheckout(
        CreateCheckoutResponse|CheckoutResponse $response,
        string|null $commerceCaseId = null,
        array $sourceLineItems = [],
    ): CheckoutResultDto {
        $paymentExecutions = [];
        $paymentResult     = null;

        if ($response instanceof CreateCheckoutResponse) {
            $paymentExecution = $response->getPaymentExecution();

            if (null !== $paymentExecution) {
                $paymentExecutions[] = $this->mapPaymentExecution($paymentExecution);
            }
            $paymentResult = $this->mapOptionalCreatePayment($response->getPaymentResponse());
        } else {
            foreach ($response->getPaymentExecutions() ?? [] as $paymentExecution) {
                $paymentExecutions[] = $this->mapPaymentExecution($paymentExecution);
            }
        }
        $statusOutput   = $response->getStatusOutput();
        $allowedActions = [];

        foreach ($response->getAllowedPaymentActions() ?? [] as $action) {
            $allowedActions[] = $action->value;
        }

        return new CheckoutResultDto(
            $response instanceof CheckoutResponse ? $response->getCommerceCaseId() : $commerceCaseId,
            $response->getCheckoutId(),
            $this->mapMoney($response->getAmountOfMoney()),
            $response->getCheckoutStatus()?->value,
            $statusOutput?->getPaymentStatus(),
            null === $statusOutput ? null : new AmountSummaryDto(
                $statusOutput->getOpenAmount(),
                $statusOutput->getCollectedAmount(),
                $statusOutput->getCancelledAmount(),
                $statusOutput->getRefundedAmount(),
                $statusOutput->getChargebackAmount(),
            ),
            $this->mapLineItems($response->getShoppingCart(), $sourceLineItems),
            $paymentExecutions,
            $allowedActions,
            $paymentResult,
            $this->mapDate($response->getCreationDateTime()),
        );
    }

    public function mapCheckoutCollection(CheckoutsResponse $response): CheckoutCollectionDto
    {
        $items = [];

        foreach ($response->getCheckouts() ?? [] as $checkout) {
            $items[] = $this->mapCheckout($checkout);
        }

        return new CheckoutCollectionDto($response->getNumberOfCheckouts() ?? \count($items), $items);
    }

    public function mapOrder(OrderResponse $response): OrderResultDto
    {
        return new OrderResultDto(
            $this->mapOptionalCreatePayment($response->getCreatePaymentResponse()),
            $this->mapLineItems($response->getShoppingCart()),
        );
    }

    public function mapDelivery(DeliverResponse $response): DeliveryResultDto
    {
        $capture = $response->getCapturePaymentResponse();

        return new DeliveryResultDto(
            $capture?->getId(),
            $this->mapMoney($capture?->getCaptureOutput()?->getAmountOfMoney()),
            $capture?->getStatus()?->value,
            $this->mapStatusDetails($capture?->getStatusOutput()),
            $this->mapLineItems($response->getShoppingCart()),
        );
    }

    public function mapCancellation(CancelResponse $response): CancellationResultDto
    {
        $payment = $response->getCancelPaymentResponse()?->getPayment();

        return new CancellationResultDto(
            $payment?->getId(),
            $payment?->getStatus()?->value,
            $this->mapStatusDetails($payment?->getStatusOutput()),
            $this->mapLineItems($response->getShoppingCart()),
        );
    }

    public function mapRefund(ReturnResponse $response): RefundResultDto
    {
        $refund = $response->getReturnPaymentResponse();

        return new RefundResultDto(
            $refund?->getId(),
            $this->mapMoney($refund?->getRefundOutput()?->getAmountOfMoney()),
            $refund?->getStatus()?->value,
            $this->mapStatusDetails($refund?->getStatusOutput()),
            $this->mapLineItems($response->getShoppingCart()),
        );
    }

    public function mapCompletePayment(CompletePaymentResponse $response): PaymentResultDto
    {
        return $this->mapPayment(
            $response->getPayment(),
            null,
            $response->getMerchantAction(),
            $response->getCreationOutput()?->getExternalReference(),
        );
    }

    public function mapAuthenticationToken(AuthenticationToken $token): AuthenticationTokenResultDto
    {
        return new AuthenticationTokenResultDto(
            $token->getToken(),
            $token->getId(),
            $this->parseDate($token->getCreationDate()),
            $this->parseDate($token->getExpirationDate()),
        );
    }

    public function mapCancelPayment(CancelPaymentResponse $response): PaymentOperationResultDto
    {
        $payment = $response->getPayment();

        return new PaymentOperationResultDto(
            paymentId: $payment?->getId(),
            amount: null,
            status: $payment?->getStatus()?->value,
            statusDetails: $this->mapStatusDetails($payment?->getStatusOutput()),
            fundSplit: $this->mapFundSplit($response->getFundSplit()),
        );
    }

    public function mapCapturePayment(CapturePaymentResponse $response): PaymentOperationResultDto
    {
        $output = $response->getCaptureOutput();

        return new PaymentOperationResultDto(
            paymentId: $response->getId(),
            amount: $this->mapMoney($output?->getAmountOfMoney()),
            status: $response->getStatus()?->value,
            statusDetails: $this->mapStatusDetails($response->getStatusOutput()),
            merchantReference: $output?->getReferences()?->getMerchantReference(),
            paymentMethod: $output?->getPaymentMethod(),
            fundSplit: $this->mapFundSplit($response->getFundSplit()),
        );
    }

    public function mapRefundPayment(RefundPaymentResponse $response): PaymentOperationResultDto
    {
        $output = $response->getRefundOutput();

        return new PaymentOperationResultDto(
            paymentId: $response->getId(),
            amount: $this->mapMoney($output?->getAmountOfMoney()),
            status: $response->getStatus()?->value,
            statusDetails: $this->mapStatusDetails($response->getStatusOutput()),
            merchantReference: $output?->getReferences()?->getMerchantReference(),
            paymentMethod: $output?->getPaymentMethod(),
            fundSplit: $this->mapFundSplit($response->getFundSplit()),
        );
    }

    public function mapPausePayment(PausePaymentResponse $response): PausePaymentResultDto
    {
        return new PausePaymentResultDto($response->getStatus()?->value);
    }

    public function mapFundSplitResponse(FundSplitResponse $response): FundSplitResultDto
    {
        return new FundSplitResultDto(
            $response->getFundSplitId(),
            $response->getPaymentExecutionId(),
            $response->getEventId(),
            $this->mapFundSplit($response->getFundSplit()),
        );
    }

    public function mapPaymentInformation(PaymentInformationResponse $response): PaymentInformationResultDto
    {
        $card   = $response->getCardPaymentDetails();
        $events = $response->getEvents();

        return new PaymentInformationResultDto(
            commerceCaseId: $response->getCommerceCaseId(),
            checkoutId: $response->getCheckoutId(),
            merchantCustomerId: $response->getMerchantCustomerId(),
            paymentInformationId: $response->getPaymentInformationId(),
            paymentChannel: $response->getPaymentChannel()?->value,
            paymentProductId: $response->getPaymentProductId(),
            terminalId: $response->getTerminalId(),
            cardAcceptorId: $response->getCardAcceptorId(),
            merchantReference: $response->getMerchantReference(),
            createdAt: $this->mapDate($response->getCreationDateTime()),
            lastUpdatedAt: $this->mapDate($response->getLastUpdated()),
            cardPaymentDetails: null === $card ? null : new CardPaymentDetailsDto(
                $card->getMaskedCardNumber(),
                $card->getPaymentProcessingToken(),
                $card->getReportingToken(),
                $card->getCardAuthorizationId(),
            ),
            events: $this->mapPaymentEvents(null === $events ? null : array_values($events)),
        );
    }

    public function mapPaymentInformationRefund(PaymentInformationRefundResponse $response): PaymentInformationRefundResultDto
    {
        $payment = $response->getPayment();
        $output  = $payment?->getPayoutOutput();

        return new PaymentInformationRefundResultDto(
            paymentExecutionId: $response->getPaymentExecutionId(),
            paymentId: $payment?->getId(),
            amount: $this->mapMoney($output?->getAmountOfMoney()),
            merchantReference: $output?->getReferences()?->getMerchantReference(),
            paymentMethod: $output?->getPaymentMethod(),
            status: $payment?->getStatus()?->value,
            statusCategory: $payment?->getStatusCategory()?->value,
        );
    }

    public function mapCreatePaymentIntent(CreatePaymentIntentResponse $response): PaymentIntentResultDto
    {
        $output   = $response->getPaymentIntentOutput();
        $redirect = $output?->getRedirectPaymentMethodSpecificOutput();
        $paypal   = $redirect?->getPaymentProduct840SpecificOutput();

        return new PaymentIntentResultDto(
            amount: $this->mapMoney($output?->getAmountOfMoney()),
            merchantReference: $output?->getReferences()?->getMerchantReference(),
            paymentIntentId: $output?->getPaymentIntentId(),
            paymentId: $output?->getPaymentId(),
            paymentProductId: $redirect?->getPaymentProductId(),
            requiresApproval: $redirect?->getRequiresApproval(),
            redirectUrl: $redirect?->getRedirectData()?->getRedirectURL(),
            addressSelectionAtPayPal: $paypal?->getAddressSelectionAtPayPal(),
            javaScriptSdkFlow: $paypal?->getJavaScriptSdkFlow(),
            lineItems: $this->mapShoppingCartData($response->getShoppingCart()),
        );
    }

    public function mapPaymentIntent(PaymentIntentResponse $response): PaymentIntentResultDto
    {
        $redirect = $response->getRedirectPaymentMethodSpecificOutput();
        $paypal   = $redirect?->getPaymentProduct840SpecificOutput();

        return new PaymentIntentResultDto(
            amount: $this->mapMoney($response->getAmountOfMoney()),
            merchantReference: $response->getReferences()?->getMerchantReference(),
            paymentIntentId: $response->getPaymentIntentId(),
            paymentId: $response->getPaymentId(),
            paymentProductId: $redirect?->getPaymentProductId(),
            requiresApproval: null,
            redirectUrl: null,
            addressSelectionAtPayPal: null,
            javaScriptSdkFlow: null,
            payPalTransactionId: $paypal?->getPayPalTransactionId(),
        );
    }

    public function mapCreatePayment(CreatePaymentResponse $response): PaymentResultDto
    {
        return $this->mapPayment(
            $response->getPayment(),
            $response->getPaymentExecutionId(),
            $response->getMerchantAction(),
            $response->getCreationOutput()?->getExternalReference(),
        );
    }

    public function mapPaymentExecution(PaymentExecution $execution): PaymentExecutionResultDto
    {
        $fundSplits = [];
        $events     = $execution->getEvents();

        foreach ($execution->getFundSplits() ?? [] as $fundSplit) {
            $mappedFundSplit = $this->mapFundSplit($fundSplit);

            if (null !== $mappedFundSplit) {
                $fundSplits[] = $mappedFundSplit;
            }
        }

        return new PaymentExecutionResultDto(
            $execution->getPaymentExecutionId(),
            $execution->getPaymentId(),
            $execution->getReferences()?->getMerchantReference(),
            $execution->getPaymentChannel()?->value,
            $this->mapDate($execution->getCreationDateTime()),
            $this->mapDate($execution->getLastUpdated()),
            $execution->getPreviousPayment(),
            $this->mapPaymentEvents(null === $events ? null : array_values($events)),
            $fundSplits,
        );
    }

    private function mapOptionalCreatePayment(CreatePaymentResponse|null $response): PaymentResultDto|null
    {
        return null === $response ? null : $this->mapCreatePayment($response);
    }

    private function mapPayment(
        PaymentResponse|null $payment,
        string|null $paymentExecutionId,
        MerchantAction|null $merchantAction,
        string|null $externalReference,
    ): PaymentResultDto {
        return new PaymentResultDto(
            $paymentExecutionId,
            $payment?->getId(),
            $payment?->getStatus()?->value,
            $this->mapStatusDetails($payment?->getStatusOutput()),
            $this->mapMerchantAction($merchantAction),
            $externalReference,
            $payment?->getPaymentOutput()?->getRedirectPaymentMethodSpecificOutput()?->getPaymentProduct840SpecificOutput()?->getPayPalTransactionId(),
        );
    }

    private function mapStatusDetails(PaymentStatusOutput|null $status): PaymentStatusDetailsDto|null
    {
        if (null === $status) {
            return null;
        }

        return new PaymentStatusDetailsDto(
            $status->getStatusCategory()?->value,
            $status->getIsCancellable(),
            $status->getIsAuthorized(),
            $status->getIsRefundable(),
        );
    }

    private function mapMerchantAction(MerchantAction|null $action): MerchantActionDto|null
    {
        if (null === $action) {
            return null;
        }

        return new MerchantActionDto($action->getActionType()?->value, $action->getRedirectData()?->getRedirectURL());
    }

    private function mapMoney(AmountOfMoney|null $money): MoneyDto|null
    {
        return null === $money ? null : new MoneyDto($money->getAmount(), $money->getCurrencyCode());
    }

    /**
     * @param list<LineItemDto> $sourceLineItems
     * @return list<LineItemResultDto>
     */
    private function mapLineItems(ShoppingCartResult|null $cart, array $sourceLineItems = []): array
    {
        $result = [];

        foreach (array_values($cart?->getItems() ?? []) as $index => $item) {
            $details = $item->getOrderLineDetails();

            if (null === $details) {
                continue;
            }
            $statuses = [];

            foreach ($details->getStatus() ?? [] as $status) {
                $statuses[] = [
                    'status'   => $status->getCartItemStatus()?->value,
                    'quantity' => $status->getQuantity(),
                ];
            }
            $sourceLineItem = $sourceLineItems[$index] ?? null;
            $result[]       = new LineItemResultDto(
                $sourceLineItem?->localId,
                $details->getId(),
                $details->getProductCode(),
                $details->getProductName() ?? $item->getInvoiceData()?->getDescription(),
                $details->getProductPrice(),
                $details->getQuantity(),
                $details->getTaxAmount(),
                $statuses,
                ProductType::tryFrom($details->getProductType()?->value ?? '') ?? $sourceLineItem?->type,
            );
        }

        return $result;
    }

    private function mapFundSplit(FundSplit|null $fundSplit): FundSplitDto|null
    {
        if (null === $fundSplit) {
            return null;
        }
        $distributions = [];

        foreach ($fundSplit->getFundDistributions() ?? [] as $distribution) {
            $distributions[] = new FundDistributionDto(
                accountId: $distribution->getAccountId(),
                amount: $distribution->getAmount(),
                type: FundDistributionType::from($distribution->getType()->value),
                id: $distribution->getId(),
                description: $distribution->getDescription(),
                merchantReference: $distribution->getMerchantReference(),
                merchantParameters: $distribution->getMerchantParameters(),
            );
        }

        return new FundSplitDto(
            fundDistributions: $distributions,
            id: $fundSplit->getId(),
            paymentEventId: $fundSplit->getPaymentEventId(),
        );
    }

    /**
     * @param list<PaymentEvent>|null $events
     * @return list<PaymentEventDto>
     */
    private function mapPaymentEvents(array|null $events): array
    {
        $result = [];

        foreach ($events ?? [] as $event) {
            $result[] = new PaymentEventDto(
                paymentEventId: $event->getPaymentEventId(),
                createdAt: $this->mapDate($event->getCreationDateTime()),
                type: $event->getType()?->value,
                amount: $this->mapMoney($event->getAmountOfMoney()),
                paymentStatus: $event->getPaymentStatus()?->value,
                cancellationReason: $event->getCancellationReason()?->value,
                returnReason: $event->getReturnReason(),
                merchantReference: $event->getMerchantReference(),
            );
        }

        return $result;
    }

    /** @return list<LineItemResultDto> */
    private function mapShoppingCartData(ShoppingCartData|null $cart): array
    {
        $result = [];

        foreach ($cart?->getItems() ?? [] as $item) {
            $details = $item->getOrderLineDetails();

            if (null === $details) {
                continue;
            }
            $result[] = new LineItemResultDto(
                localId: null,
                payoneItemId: null,
                productNumber: $details->getProductCode(),
                label: $details->getProductName() ?? $item->getInvoiceData()?->getDescription(),
                unitPrice: $details->getProductPrice(),
                quantity: $details->getQuantity(),
                taxAmount: $details->getTaxAmount(),
                statuses: [],
                type: ProductType::tryFrom($details->getProductType()?->value ?? ''),
            );
        }

        return $result;
    }

    private function mapCustomer(Customer|null $customer): CustomerDto|null
    {
        if (null === $customer) {
            return null;
        }
        $name    = $customer->getPersonalInformation()?->getName();
        $address = $customer->getBillingAddress();

        return new CustomerDto(
            merchantCustomerId: $customer->getMerchantCustomerId(),
            billingAddress: null === $address ? null : new AddressDto(
                street: $address->getStreet() ?? '',
                houseNumber: $address->getHouseNumber() ?? '',
                zip: $address->getZip() ?? '',
                city: $address->getCity() ?? '',
                countryCode: $address->getCountryCode() ?? '',
                additionalInfo: $address->getAdditionalInfo(),
                state: $address->getState(),
            ),
            email: $customer->getContactDetails()?->getEmailAddress(),
            phoneNumber: $customer->getContactDetails()?->getPhoneNumber(),
            firstName: $name?->getFirstName(),
            surname: $name?->getSurname(),
            title: $name?->getTitle(),
            companyName: $customer->getCompanyInformation()?->getName(),
            locale: $customer->getLocale(),
            fiscalNumber: $customer->getFiscalNumber(),
            dateOfBirth: $customer->getPersonalInformation()?->getDateOfBirth(),
        );
    }

    private function mapDate(\DateTimeInterface|null $date): \DateTimeImmutable|null
    {
        return null === $date ? null : \DateTimeImmutable::createFromInterface($date);
    }

    private function parseDate(string|null $date): \DateTimeImmutable|null
    {
        if (null === $date || '' === $date) {
            return null;
        }

        try {
            return new \DateTimeImmutable($date);
        } catch (\Exception) {
            return null;
        }
    }
}
