<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum AuthorizationMode: string
{
    case PreAuthorization = 'PRE_AUTHORIZATION';
    case Sale             = 'SALE';
}
