<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Mapper;

use PayoneCommercePlatform\Sdk\Models\CancelItem;
use PayoneCommercePlatform\Sdk\Models\CancellationReason;
use PayoneCommercePlatform\Sdk\Models\CancelRequest;
use PayoneCommercePlatform\Sdk\Models\CancelType;
use PayoneCommercePlatform\Sdk\Models\DeliverItem;
use PayoneCommercePlatform\Sdk\Models\DeliverRequest;
use PayoneCommercePlatform\Sdk\Models\DeliverType;
use PayoneCommercePlatform\Sdk\Models\OrderItem;
use PayoneCommercePlatform\Sdk\Models\OrderRequest;
use PayoneCommercePlatform\Sdk\Models\OrderType;
use PayoneCommercePlatform\Sdk\Models\ReturnItem;
use PayoneCommercePlatform\Sdk\Models\ReturnRequest;
use PayoneCommercePlatform\Sdk\Models\ReturnType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\QuantityItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneMappingException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CancelOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CreateOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\DeliverOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\ReturnOrderRequest;

final readonly class OrderManagementSdkMapper
{
    public function __construct(
        private CommonSdkMapper $commonMapper,
        private PaymentMethodSdkMapper $paymentMethodMapper,
    ) {
    }

    public function mapCreateOrderRequest(CreateOrderRequest $request): OrderRequest
    {
        return new OrderRequest(
            orderReferences: $this->commonMapper->mapReference($request->reference),
            orderType: OrderType::from($request->type->value),
            items: $this->mapOrderItems($request->type, $request->items),
            paymentMethodSpecificInput: $this->paymentMethodMapper->map($request->paymentMethod),
        );
    }

    public function mapDeliverRequest(DeliverOrderRequest $request): DeliverRequest
    {
        return new DeliverRequest(
            deliverType: DeliverType::from($request->type->value),
            isFinal: $request->final,
            cancellationReason: null === $request->cancellationReason
                ? null
                : CancellationReason::from($request->cancellationReason->value),
            deliverItems: $this->mapDeliverItems($request->type, $request->items),
        );
    }

    public function mapCancelRequest(CancelOrderRequest $request): CancelRequest
    {
        return new CancelRequest(
            cancelType: CancelType::from($request->type->value),
            cancellationReason: null === $request->cancellationReason
                ? null
                : CancellationReason::from($request->cancellationReason->value),
            cancelItems: $this->mapCancelItems($request->type, $request->items),
        );
    }

    public function mapReturnRequest(ReturnOrderRequest $request): ReturnRequest
    {
        return new ReturnRequest(
            returnType: ReturnType::from($request->type->value),
            returnReason: $request->reason,
            returnItems: $this->mapReturnItems($request->type, $request->items),
        );
    }

    /**
     * @param list<QuantityItemDto> $items
     * @return list<OrderItem>|null
     */
    private function mapOrderItems(OperationType $type, array $items): array|null
    {
        $this->validateItems($type, $items);

        if (OperationType::Full === $type) {
            return null;
        }

        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = new OrderItem($item->payoneItemId, $item->quantity);
        }

        return $mapped;
    }

    /**
     * @param list<QuantityItemDto> $items
     * @return list<DeliverItem>|null
     */
    private function mapDeliverItems(OperationType $type, array $items): array|null
    {
        $this->validateItems($type, $items);

        if (OperationType::Full === $type) {
            return null;
        }

        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = new DeliverItem($item->payoneItemId, $item->quantity);
        }

        return $mapped;
    }

    /**
     * @param list<QuantityItemDto> $items
     * @return list<CancelItem>|null
     */
    private function mapCancelItems(OperationType $type, array $items): array|null
    {
        $this->validateItems($type, $items);

        if (OperationType::Full === $type) {
            return null;
        }

        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = new CancelItem($item->payoneItemId, $item->quantity);
        }

        return $mapped;
    }

    /**
     * @param list<QuantityItemDto> $items
     * @return list<ReturnItem>|null
     */
    private function mapReturnItems(OperationType $type, array $items): array|null
    {
        $this->validateItems($type, $items);

        if (OperationType::Full === $type) {
            return null;
        }

        $mapped = [];
        foreach ($items as $item) {
            $mapped[] = new ReturnItem($item->payoneItemId, $item->quantity);
        }

        return $mapped;
    }

    /** @param list<QuantityItemDto> $items */
    private function validateItems(OperationType $type, array $items): void
    {
        if (OperationType::Partial === $type && [] === $items) {
            throw new PayoneMappingException('Partial order-management operations require at least one item.');
        }
    }
}
