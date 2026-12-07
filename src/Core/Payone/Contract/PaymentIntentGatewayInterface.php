<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Contract;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentIntent\PaymentIntentResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent\CreatePaymentIntentRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentIntent\GetPaymentIntentRequest;

interface PaymentIntentGatewayInterface
{
    public function create(CreatePaymentIntentRequest $request): PaymentIntentResultDto;

    public function get(GetPaymentIntentRequest $request): PaymentIntentResultDto;
}
