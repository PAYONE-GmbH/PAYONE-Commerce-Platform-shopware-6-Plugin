<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\OrderManagementCheckoutActionsApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\OrderManagementGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\CancellationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\DeliveryResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\OrderResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\OrderManagement\RefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\OrderManagementSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CancelOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\CreateOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\DeliverOrderRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement\ReturnOrderRequest;

final readonly class PayoneOrderManagementGateway implements OrderManagementGatewayInterface
{
    public function __construct(
        private OrderManagementCheckoutActionsApiClient $client,
        private OrderManagementSdkMapper $mapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function createOrder(CreateOrderRequest $request): OrderResultDto
    {
        try {
            return $this->responseMapper->mapOrder($this->client->createOrder(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapCreateOrderRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function deliver(DeliverOrderRequest $request): DeliveryResultDto
    {
        try {
            return $this->responseMapper->mapDelivery($this->client->deliverOrder(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapDeliverRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function cancel(CancelOrderRequest $request): CancellationResultDto
    {
        try {
            return $this->responseMapper->mapCancellation($this->client->cancelOrder(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapCancelRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function return(ReturnOrderRequest $request): RefundResultDto
    {
        try {
            return $this->responseMapper->mapRefund($this->client->returnOrder(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapReturnRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
