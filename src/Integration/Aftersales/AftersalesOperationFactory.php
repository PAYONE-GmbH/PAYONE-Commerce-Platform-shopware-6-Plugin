<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\CancellationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\RefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PausePaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution\PaymentOperationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\CancellationReason;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CancelOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\DeliverOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\ReturnOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\PausePaymentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution\RefundPaymentExecutionRequest;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
final readonly class AftersalesOperationFactory
{
    public function __construct(
        private AftersalesItemSelector $items,
        private PcpPaymentMethodRegistry $methods,
    ) {
    }

    /**
     * @param TransactionRecord $record
     * @param array<string, positive-int> $selection
     * @param array<string, int> $refundedQuantities see {@see OperationStore::refundedQuantities()}
     */
    public function create(
        array $record,
        CheckoutResultDto $checkout,
        PayoneGatewayFactoryInterface $gateway,
        string $action,
        array $selection,
        bool $final,
        string $reason,
        int|null $refundAmount,
        bool $acceptExecutionFlow,
        array $refundedQuantities = [],
    ): PreparedAftersalesOperation {
        $caseId     = $record['commerce_case_id'] ?? throw new \InvalidArgumentException('Missing PAYONE commerce case.');
        $checkoutId = $record['checkout_id'] ?? throw new \InvalidArgumentException('Missing PAYONE checkout.');

        if ('pause' === $action) {
            return $this->pause($record, $checkout, $gateway, $caseId, $checkoutId, $acceptExecutionFlow);
        }

        if ('execution' === $record['payment_flow']) {
            return $this->executionRefund(
                $record,
                $checkout,
                $gateway,
                $caseId,
                $checkoutId,
                $action,
                $selection,
                $reason,
                $refundAmount,
                $refundedQuantities,
            );
        }

        return $this->orderManagement(
            $record,
            $checkout,
            $gateway,
            $caseId,
            $checkoutId,
            $action,
            $selection,
            $final,
            $reason,
        );
    }

    /** @param TransactionRecord $record */
    private function pause(
        array $record,
        CheckoutResultDto $checkout,
        PayoneGatewayFactoryInterface $gateway,
        string $caseId,
        string $checkoutId,
        bool $acceptExecutionFlow,
    ): PreparedAftersalesOperation {
        if (!$acceptExecutionFlow
            || true !== $this->methods->getByTechnicalName($record['technical_name'])?->isPausable()
            || null === $record['payment_execution_id']
            || !in_array('PAYMENT_EXECUTION', $checkout->allowedPaymentActions, true)) {
            throw new \InvalidArgumentException('Pause requires confirmation of the Payment Execution flow.');
        }

        if ('paid' !== $record['state'] || 'PAUSED' === ($record['snapshot']['status'] ?? '')) {
            throw new \InvalidArgumentException('Only captured, unpaused BNPL payments can be paused.');
        }

        foreach ($checkout->lineItems as $item) {
            foreach ($item->statuses as $status) {
                if ('ORDERED' === $status['status'] && ($status['quantity'] ?? 0) > 0) {
                    throw new \InvalidArgumentException('Deliver all items before switching to Payment Execution.');
                }
            }
        }

        $request = new PausePaymentRequest(
            $record['merchant_id'],
            $caseId,
            $checkoutId,
            $record['payment_execution_id'],
        );

        return new PreparedAftersalesOperation(
            $request,
            static fn (): PausePaymentResultDto => $gateway->paymentExecution()->pause($request),
            [],
            true,
        );
    }

    /**
     * The amount is what PAYONE refunds; the optional item selection only records which quantities it covers.
     *
     * @param TransactionRecord $record
     * @param array<string, positive-int> $selection
     * @param array<string, int> $refundedQuantities
     */
    private function executionRefund(
        array $record,
        CheckoutResultDto $checkout,
        PayoneGatewayFactoryInterface $gateway,
        string $caseId,
        string $checkoutId,
        string $action,
        array $selection,
        string $reason,
        int|null $refundAmount,
        array $refundedQuantities,
    ): PreparedAftersalesOperation {
        if ('refund' !== $action || null === $record['payment_execution_id']
            || !in_array('PAYMENT_EXECUTION', $checkout->allowedPaymentActions, true)) {
            throw new \InvalidArgumentException('This checkout requires amount-based Payment Execution refunds.');
        }

        foreach ($selection as $id => $quantity) {
            $item = null;

            foreach ($record['snapshot']['items'] ?? [] as $candidate) {
                if ($id === $candidate['id'] && 'DISCOUNT' !== $candidate['type']) {
                    $item = $candidate;
                }
            }

            if (null === $item || $quantity > $item['quantity'] - ($refundedQuantities[$id] ?? 0)) {
                throw new \InvalidArgumentException('Selected quantity exceeds the refundable quantity.');
            }
        }

        $remaining = $record['snapshot']['amounts']['collected'] ?? 0;
        $refundAmount ??= $remaining;

        if ($refundAmount <= 0 || $refundAmount > $remaining) {
            throw new \InvalidArgumentException('Refund exceeds the remaining captured amount.');
        }

        $request = new RefundPaymentExecutionRequest(
            $record['merchant_id'],
            $caseId,
            $checkoutId,
            $record['payment_execution_id'],
            new MoneyDto($refundAmount, $record['currency']),
            returnReason: $reason ?: 'Customer return',
        );

        return new PreparedAftersalesOperation(
            $request,
            static fn (): PaymentOperationResultDto => $gateway->paymentExecution()->refund($request),
            [] === $selection ? [ 'refundAmount' => $refundAmount ] : [ 'refundAmount' => $refundAmount, 'items' => $selection ],
        );
    }

    /**
     * @param TransactionRecord $record
     * @param array<string, positive-int> $selection
     */
    private function orderManagement(
        array $record,
        CheckoutResultDto $checkout,
        PayoneGatewayFactoryInterface $gateway,
        string $caseId,
        string $checkoutId,
        string $action,
        array $selection,
        bool $final,
        string $reason,
    ): PreparedAftersalesOperation {
        if (!in_array('ORDER_MANAGEMENT', $checkout->allowedPaymentActions, true)) {
            throw new \InvalidArgumentException('Order Management is not allowed for this checkout.');
        }

        $items = $this->items->select($checkout->lineItems, $action, $selection);

        if ([] === $items) {
            throw new \InvalidArgumentException('No eligible items are selected.');
        }

        $quantities = [];

        foreach ($items as $item) {
            $quantities[$item->payoneItemId] = $item->quantity;
        }

        $all         = count($items) === count($checkout->lineItems);
        $hasDiscount = false;

        foreach ($checkout->lineItems as $line) {
            $quantity    = null === $line->payoneItemId ? 0 : $quantities[$line->payoneItemId] ?? 0;
            $all         = $all && $quantity === $line->quantity;
            $hasDiscount = $hasDiscount || ProductType::Discount === $line->type;
        }

        if ($hasDiscount && !$all) {
            throw new \InvalidArgumentException('PAYONE only allows full cart aftersales when a discount is present.');
        }

        $type         = $all ? OperationType::Full : OperationType::Partial;
        $requestItems = $all ? [] : $items;
        $isFinal      = $all || $final;
        $cancelReason = CancellationReason::tryFrom($reason) ?? CancellationReason::ConsumerRequest;
        $request      = match ($action) {
            'capture' => new DeliverOrderRequest(
                $record['merchant_id'],
                $caseId,
                $checkoutId,
                $type,
                $isFinal,
                $requestItems,
                $isFinal ? CancellationReason::OrderShippedInFull : null,
            ),
            'refund'  => new ReturnOrderRequest(
                $record['merchant_id'],
                $caseId,
                $checkoutId,
                $type,
                $requestItems,
                $reason ?: 'Customer return',
            ),
            'cancel'  => new CancelOrderRequest(
                $record['merchant_id'],
                $caseId,
                $checkoutId,
                $type,
                $requestItems,
                $cancelReason,
            ),
            default   => throw new \InvalidArgumentException('Invalid Order Management action.'),
        };
        $call = match (true) {
            $request instanceof DeliverOrderRequest => static fn (): DeliveryResultDto => $gateway->orderManagement()->deliver($request),
            $request instanceof ReturnOrderRequest  => static fn (): RefundResultDto => $gateway->orderManagement()->return($request),
            $request instanceof CancelOrderRequest  => static fn (): CancellationResultDto => $gateway->orderManagement()->cancel($request),
            default                                 => throw new \LogicException('Unsupported Order Management request.'),
        };
        $plan = [ 'items' => [] ];

        foreach ($items as $item) {
            foreach ($checkout->lineItems as $line) {
                if ($line->payoneItemId === $item->payoneItemId) {
                    $localId = $line->localId
                        ?? throw new \UnexpectedValueException('Missing Shopware line item binding.');
                    $plan['items'][$localId] = $item->quantity;
                }
            }
        }

        return new PreparedAftersalesOperation($request, $call, $plan);
    }
}
