<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum CancellationReason: string
{
    case ConsumerRequest         = 'CONSUMER_REQUEST';
    case Undeliverable           = 'UNDELIVERABLE';
    case Duplicate               = 'DUPLICATE';
    case Fraudulent              = 'FRAUDULENT';
    case OrderShippedInFull      = 'ORDER_SHIPPED_IN_FULL';
    case AutomatedShipmentFailed = 'AUTOMATED_SHIPMENT_FAILED';
}
