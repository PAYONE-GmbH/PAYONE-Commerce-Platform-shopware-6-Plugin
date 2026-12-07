<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum MandateRecurrenceType: string
{
    case Unique    = 'UNIQUE';
    case Recurring = 'RECURRING';
}
