<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Struct;

/**
 * Marker interface for a payment method's typed `extraConfig` read-model. Instances are built by
 * that method's own PcpExtraConfigDenormalizerInterface in the provider's folder, not by the struct itself.
 */
interface PcpExtraConfigInterface
{
}
