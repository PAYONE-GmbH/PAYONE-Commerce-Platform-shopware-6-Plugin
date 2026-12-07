<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\PaymentInformationApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentInformationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationRefundResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentInformation\PaymentInformationResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentInformationSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\CreatePaymentInformationRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\GetPaymentInformationRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentInformation\RefundPaymentInformationRequest;

final readonly class PayonePaymentInformationGateway implements PaymentInformationGatewayInterface
{
    public function __construct(
        private PaymentInformationApiClient $client,
        private PaymentInformationSdkMapper $mapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function create(CreatePaymentInformationRequest $request): PaymentInformationResultDto
    {
        try {
            return $this->responseMapper->mapPaymentInformation($this->client->createPaymentInformation(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $this->mapper->mapCreateRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function get(GetPaymentInformationRequest $request): PaymentInformationResultDto
    {
        try {
            return $this->responseMapper->mapPaymentInformation($this->client->getPaymentInformation(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $request->paymentInformationId,
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }

    #[\Override]
    public function refund(RefundPaymentInformationRequest $request): PaymentInformationRefundResultDto
    {
        try {
            return $this->responseMapper->mapPaymentInformationRefund($this->client->refundPaymentInformation(
                $request->merchantId,
                $request->commerceCaseId,
                $request->checkoutId,
                $request->paymentInformationId,
                $this->mapper->mapRefundRequest($request),
            ));
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
