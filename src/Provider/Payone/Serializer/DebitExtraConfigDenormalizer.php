<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\DebitExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class DebitExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): DebitExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                DebitExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        return new DebitExtraConfig(
            creditorId: (string) ($data['creditorId'] ?? ''),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return DebitExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ DebitExtraConfig::class => false ];
    }
}
