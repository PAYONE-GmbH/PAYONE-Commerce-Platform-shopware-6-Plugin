<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\PayPal\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\PayPal\Struct\PayPalV2ExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class PayPalV2ExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): PayPalV2ExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                PayPalV2ExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        /** @var mixed $merchantId */
        $merchantId = $data['payPalMerchantId'] ?? null;

        return new PayPalV2ExtraConfig(
            addressSelectionAtPayPal: (bool) ($data['addressSelectionAtPayPal'] ?? false),
            javaScriptSdkFlow: (bool) ($data['javaScriptSdkFlow'] ?? false),
            payPalMerchantId: \is_string($merchantId) ? trim($merchantId) : '',
            payLaterEnabled: (bool) ($data['payLaterEnabled'] ?? false),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return PayPalV2ExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ PayPalV2ExtraConfig::class => false ];
    }
}
