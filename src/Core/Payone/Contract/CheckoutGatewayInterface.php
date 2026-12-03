<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutCollectionDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CompleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\CreateCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\DeleteCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutsRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\UpdateCheckoutRequest;

interface CheckoutGatewayInterface
{
    public function create(CreateCheckoutRequest $request): CheckoutResultDto;

    public function get(GetCheckoutRequest $request): CheckoutResultDto;

    public function search(GetCheckoutsRequest $request): CheckoutCollectionDto;

    public function update(UpdateCheckoutRequest $request): void;

    public function delete(DeleteCheckoutRequest $request): void;

    public function complete(CompleteCheckoutRequest $request): PaymentResultDto;
}
