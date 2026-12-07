<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Enum;

enum RefreshType: string
{
    case PaymentEvents          = 'PAYMENT_EVENTS';
    case PaymentProviderDetails = 'PAYMENT_PROVIDER_DETAILS';
}
