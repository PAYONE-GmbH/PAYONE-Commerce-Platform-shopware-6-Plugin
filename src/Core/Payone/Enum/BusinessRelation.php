<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum BusinessRelation: string
{
    case B2C = 'B2C';
    case B2B = 'B2B';
}
