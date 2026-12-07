<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum PaymentChannel: string
{
    case Ecommerce = 'ECOMMERCE';
    case Pos       = 'POS';
}
