<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Sdk\ApiClient\AuthenticationApiClient;
use PayoneCommercePlatform\Sdk\Errors\ApiErrorResponseException;
use PayoneCommercePlatform\Sdk\Errors\ApiResponseRetrievalException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\AuthenticationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Authentication\AuthenticationTokenResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Authentication\GetAuthenticationTokensRequest;

final readonly class PayoneAuthenticationGateway implements AuthenticationGatewayInterface
{
    public function __construct(
        private AuthenticationApiClient $client,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function createToken(GetAuthenticationTokensRequest $request): AuthenticationTokenResultDto
    {
        try {
            return $this->responseMapper->mapAuthenticationToken(
                $this->client->getAuthenticationTokens($request->merchantId, $request->requestId),
            );
        } catch (ApiErrorResponseException|ApiResponseRetrievalException $exception) {
            throw $this->errorMapper->map($exception);
        }
    }
}
