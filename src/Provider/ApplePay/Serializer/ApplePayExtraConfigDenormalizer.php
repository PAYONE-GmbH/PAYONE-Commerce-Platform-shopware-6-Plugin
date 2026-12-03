<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class ApplePayExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): ApplePayExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                ApplePayExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        /** @var list<string> $supportedNetworks */
        $supportedNetworks = \is_array($data['supportedNetworks'] ?? null)
            ? $data['supportedNetworks']
            : ApplePayExtraConfig::DEFAULT_SUPPORTED_NETWORKS;

        return new ApplePayExtraConfig(
            merchantIdentifier: (string) ($data['merchantIdentifier'] ?? ''),
            displayName: (string) ($data['displayName'] ?? ''),
            domainName: (string) ($data['domainName'] ?? ''),
            supportedNetworks: $supportedNetworks,
            domainAssociation: (string) ($data['domainAssociation'] ?? ''),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return ApplePayExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ ApplePayExtraConfig::class => false ];
    }
}
