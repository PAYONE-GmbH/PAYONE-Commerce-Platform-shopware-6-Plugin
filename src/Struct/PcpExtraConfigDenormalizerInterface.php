<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Struct;

use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Builds a payment method's typed extra config from the profile's raw `extraConfig`. Implementations live in the
 * provider's folder and are collected by tag, so PaymentProfileResolver needs no list of them.
 */
interface PcpExtraConfigDenormalizerInterface extends DenormalizerInterface
{
}
