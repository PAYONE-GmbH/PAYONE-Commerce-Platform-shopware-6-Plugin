<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum ProductType: string
{
    case Goods       = 'GOODS';
    case Shipment    = 'SHIPMENT';
    case HandlingFee = 'HANDLING_FEE';
    case Discount    = 'DISCOUNT';
}
