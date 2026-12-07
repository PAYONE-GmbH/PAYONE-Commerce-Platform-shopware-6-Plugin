<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\ApiCredentialsDto;

interface PayoneGatewayFactoryInterface
{
    public function forCredentials(ApiCredentialsDto $credentials): self;

    public function commerceCase(string|null $salesChannelId = null): CommerceCaseGatewayInterface;

    public function checkout(string|null $salesChannelId = null): CheckoutGatewayInterface;

    public function orderManagement(string|null $salesChannelId = null): OrderManagementGatewayInterface;

    public function authentication(string|null $salesChannelId = null): AuthenticationGatewayInterface;

    public function paymentExecution(string|null $salesChannelId = null): PaymentExecutionGatewayInterface;

    public function paymentInformation(string|null $salesChannelId = null): PaymentInformationGatewayInterface;

    public function paymentIntent(string|null $salesChannelId = null): PaymentIntentGatewayInterface;

    public function authenticationByCredentials(ApiCredentialsDto $credentials): AuthenticationGatewayInterface;
}
