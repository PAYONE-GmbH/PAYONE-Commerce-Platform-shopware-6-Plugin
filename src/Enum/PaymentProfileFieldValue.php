<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Enum;

/**
 * Sentinel stored in an "inheritable" `PaymentProfile` field (credentials, status mappings, ...) to mean
 * "not overridden on this profile, fall back to the plugin's general configuration".
 */
enum PaymentProfileFieldValue: string
{
    case Inherit = 'inherit';
}
