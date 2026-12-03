<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\CancellationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\OrderResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\RefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CancelOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CreateOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\DeliverOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\ReturnOrderRequest;

interface OrderManagementGatewayInterface
{
    public function createOrder(CreateOrderRequest $request): OrderResultDto;

    public function deliver(DeliverOrderRequest $request): DeliveryResultDto;

    public function cancel(CancelOrderRequest $request): CancellationResultDto;

    public function return(ReturnOrderRequest $request): RefundResultDto;
}
