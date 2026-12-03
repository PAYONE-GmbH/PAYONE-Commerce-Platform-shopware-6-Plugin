<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

interface PaymentMethodDto
{
    public function paymentProductId(): int;
}
