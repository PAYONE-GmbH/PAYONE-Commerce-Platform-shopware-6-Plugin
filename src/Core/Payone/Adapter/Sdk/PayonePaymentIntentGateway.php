<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\PaymentIntentApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentIntentGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentIntent\PaymentIntentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentIntentSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent\CreatePaymentIntentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent\GetPaymentIntentRequest;

final readonly class PayonePaymentIntentGateway implements PaymentIntentGatewayInterface
{
    public function __construct(
        private PaymentIntentApiClient $client,
        private PaymentIntentSdkMapper $mapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function create(CreatePaymentIntentRequest $request): PaymentIntentResultDto
    {
        try {
            return $this->responseMapper->mapCreatePaymentIntent($this->client->createPaymentIntent(
                $request->merchantId,
                $this->mapper->mapCreateRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function get(GetPaymentIntentRequest $request): PaymentIntentResultDto
    {
        try {
            return $this->responseMapper->mapPaymentIntent($this->client->getPaymentIntent(
                $request->merchantId,
                $request->paymentIntentId,
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
