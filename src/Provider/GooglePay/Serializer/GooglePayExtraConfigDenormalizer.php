<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\GooglePay\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\GooglePay\Struct\GooglePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class GooglePayExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): GooglePayExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                GooglePayExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        return new GooglePayExtraConfig(
            merchantId: (string) ($data['merchantId'] ?? ''),
            merchantName: (string) ($data['merchantName'] ?? ''),
            buttonColor: (string) ($data['buttonColor'] ?? 'default'),
            buttonType: (string) ($data['buttonType'] ?? 'pay'),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return GooglePayExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ GooglePayExtraConfig::class => false ];
    }
}
