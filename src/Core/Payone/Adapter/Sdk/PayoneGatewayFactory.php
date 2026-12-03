<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Adapter\Sdk;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\ApiCredentialsProviderInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\AuthenticationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CheckoutGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\CommerceCaseGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\OrderManagementGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentExecutionGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentInformationGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PaymentIntentGatewayInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CheckoutSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\CommerceCaseSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\OrderManagementSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentExecutionSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentInformationSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PaymentIntentSdkMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\PayoneErrorMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkQueryMapper;
use PayoneCommercePlatform\Shopware6\Core\Payone\Mapper\SdkResponseMapper;

final readonly class PayoneGatewayFactory implements PayoneGatewayFactoryInterface
{
    public function __construct(
        private SdkApiClientFactory $clientFactory,
        private ApiCredentialsProviderInterface $credentialsProvider,
        private CommerceCaseSdkMapper $commerceCaseMapper,
        private CheckoutSdkMapper $checkoutMapper,
        private OrderManagementSdkMapper $orderManagementMapper,
        private PaymentExecutionSdkMapper $paymentExecutionMapper,
        private PaymentInformationSdkMapper $paymentInformationMapper,
        private PaymentIntentSdkMapper $paymentIntentMapper,
        private SdkQueryMapper $queryMapper,
        private SdkResponseMapper $responseMapper,
        private PayoneErrorMapper $errorMapper,
    ) {
    }

    #[\Override]
    public function forCredentials(ApiCredentialsDto $credentials): PayoneGatewayFactoryInterface
    {
        return new self(
            $this->clientFactory,
            new class($credentials) implements ApiCredentialsProviderInterface {
                public function __construct(
                    private readonly ApiCredentialsDto $credentials,
                ) {
                }

                #[\Override]
                public function get(string|null $salesChannelId = null): ApiCredentialsDto
                {
                    return $this->credentials;
                }
            },
            $this->commerceCaseMapper,
            $this->checkoutMapper,
            $this->orderManagementMapper,
            $this->paymentExecutionMapper,
            $this->paymentInformationMapper,
            $this->paymentIntentMapper,
            $this->queryMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function commerceCase(string|null $salesChannelId = null): CommerceCaseGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayoneCommerceCaseGateway(
            $this->clientFactory->commerceCase($credentials),
            $this->commerceCaseMapper,
            $this->queryMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function checkout(string|null $salesChannelId = null): CheckoutGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayoneCheckoutGateway(
            $this->clientFactory->checkout($credentials),
            $this->checkoutMapper,
            $this->queryMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function orderManagement(string|null $salesChannelId = null): OrderManagementGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayoneOrderManagementGateway(
            $this->clientFactory->orderManagement($credentials),
            $this->orderManagementMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function authentication(string|null $salesChannelId = null): AuthenticationGatewayInterface
    {
        return $this->authenticationByCredentials($this->credentialsProvider->get($salesChannelId));
    }

    #[\Override]
    public function paymentExecution(string|null $salesChannelId = null): PaymentExecutionGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayonePaymentExecutionGateway(
            $this->clientFactory->paymentExecution($credentials),
            $this->paymentExecutionMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function paymentInformation(string|null $salesChannelId = null): PaymentInformationGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayonePaymentInformationGateway(
            $this->clientFactory->paymentInformation($credentials),
            $this->paymentInformationMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function paymentIntent(string|null $salesChannelId = null): PaymentIntentGatewayInterface
    {
        $credentials = $this->credentialsProvider->get($salesChannelId);

        return new PayonePaymentIntentGateway(
            $this->clientFactory->paymentIntent($credentials),
            $this->paymentIntentMapper,
            $this->responseMapper,
            $this->errorMapper,
        );
    }

    #[\Override]
    public function authenticationByCredentials(ApiCredentialsDto $credentials): AuthenticationGatewayInterface
    {
        return new PayoneAuthenticationGateway(
            $this->clientFactory->authentication($credentials),
            $this->responseMapper,
            $this->errorMapper,
        );
    }
}
