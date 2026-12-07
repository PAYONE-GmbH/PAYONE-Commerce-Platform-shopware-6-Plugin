<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Wero\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\Wero\Struct\WeroExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class WeroExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): WeroExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                WeroExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        $countries = $data['allowedCountries'] ?? WeroExtraConfig::DEFAULT_ALLOWED_COUNTRIES;

        if (!\is_array($countries)) {
            throw new NotNormalizableValueException('Expected a list of country codes for "allowedCountries".');
        }

        return new WeroExtraConfig(
            captureTrigger: (string) ($data['captureTrigger'] ?? 'shipping'),
            allowedCountries: array_values(array_map(static fn (mixed $iso): string => strtoupper((string) $iso), $countries)),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return WeroExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ WeroExtraConfig::class => false ];
    }
}
