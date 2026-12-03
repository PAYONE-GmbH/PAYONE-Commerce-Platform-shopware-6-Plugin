<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\CommerceCaseApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CommerceCaseGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\CommerceCase\CommerceCaseResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommerceCaseSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkQueryMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\CreateCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCasesRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\UpdateCommerceCaseRequest;

final readonly class PayoneCommerceCaseGateway implements CommerceCaseGatewayInterface
{
    public function __construct(
        private CommerceCaseApiClient $client,
        private CommerceCaseSdkMapper $mapper,
        private SdkQueryMapper $queryMapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function create(CreateCommerceCaseRequest $request): CommerceCaseResultDto
    {
        try {
            $response = $this->client->createCommerceCase(
                $request->merchantId,
                $this->mapper->mapCreateRequest($request),
            );

            return $this->responseMapper->mapCommerceCase($response, $request->checkout?->lineItems ?? []);
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function get(GetCommerceCaseRequest $request): CommerceCaseResultDto
    {
        try {
            return $this->responseMapper->mapCommerceCase(
                $this->client->getCommerceCase($request->merchantId, $request->commerceCaseId),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function search(GetCommerceCasesRequest $request): CommerceCaseCollectionDto
    {
        try {
            return $this->responseMapper->mapCommerceCaseCollection(
                array_values(
                    $this->client->getCommerceCases(
                        $request->merchantId,
                        $this->queryMapper->mapCommerceCases($request),
                    ),
                ),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function updateCustomer(UpdateCommerceCaseRequest $request): void
    {
        try {
            $this->client->updateCommerceCase(
                $request->merchantId,
                $request->commerceCaseId,
                $this->mapper->mapUpdateCustomerRequest($request),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
