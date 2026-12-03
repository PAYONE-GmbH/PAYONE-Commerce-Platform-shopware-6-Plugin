<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum OperationType: string
{
    case Full    = 'FULL';
    case Partial = 'PARTIAL';
}
