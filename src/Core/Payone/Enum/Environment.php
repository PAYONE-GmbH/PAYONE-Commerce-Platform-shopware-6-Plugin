<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum Environment: string
{
    case Live = 'live';
    case Test = 'test';
}
