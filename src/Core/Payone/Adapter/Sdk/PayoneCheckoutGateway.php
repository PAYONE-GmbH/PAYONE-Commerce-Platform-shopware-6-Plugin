<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\CheckoutApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CheckoutGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CheckoutSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkQueryMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CompleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CreateCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\DeleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutsRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\UpdateCheckoutRequest;

final readonly class PayoneCheckoutGateway implements CheckoutGatewayInterface
{
    public function __construct(
        private CheckoutApiClient $client,
        private CheckoutSdkMapper $mapper,
        private SdkQueryMapper $queryMapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function create(CreateCheckoutRequest $request): CheckoutResultDto
    {
        try {
            $response = $this->client->createCheckout(
                $request->merchantId,
                $request->commerceCaseId,
                $this->mapper->mapCreateRequest($request),
            );

            return $this->responseMapper->mapCheckout($response, $request->commerceCaseId, $request->checkout->lineItems);
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function get(GetCheckoutRequest $request): CheckoutResultDto
    {
        try {
            return $this->responseMapper->mapCheckout($this->client->getCheckout(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function search(GetCheckoutsRequest $request): CheckoutCollectionDto
    {
        try {
            return $this->responseMapper->mapCheckoutCollection(
                $this->client->getCheckouts($request->merchantId, $this->queryMapper->mapCheckouts($request)),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function update(UpdateCheckoutRequest $request): void
    {
        try {
            $this->client->updateCheckout(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapUpdateRequest($request),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function delete(DeleteCheckoutRequest $request): void
    {
        try {
            $this->client->deleteCheckout($request->merchantId, $request->commerceCaseId, $request->checkoutId);
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function complete(CompleteCheckoutRequest $request): PaymentResultDto
    {
        try {
            return $this->responseMapper->mapCompletePayment($this->client->completeCheckout(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapCompleteRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
