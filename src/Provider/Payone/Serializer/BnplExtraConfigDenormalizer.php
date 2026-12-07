<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Payone\Serializer;

use PayoneCommercePlatform\Shopware6\Provider\Payone\Struct\BnplExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigDenormalizerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

final class BnplExtraConfigDenormalizer implements PcpExtraConfigDenormalizerInterface
{
    #[\Override]
    public function denormalize(
        $data,
        string $type,
        string|null $format = null,
        array $context = [],
    ): BnplExtraConfig {
        if (!\is_array($data)) {
            throw new NotNormalizableValueException(\sprintf(
                'Expected an array to denormalize "%s", got "%s".',
                BnplExtraConfig::class,
                \get_debug_type($data),
            ));
        }

        return new BnplExtraConfig(
            paylaPartnerId: (string) ($data['paylaPartnerId'] ?? ''),
            paylaMerchantId: (string) ($data['paylaMerchantId'] ?? ''),
            bnplTermsUrl: (string) ($data['bnplTermsUrl'] ?? ''),
            bnplPrivacyUrl: (string) ($data['bnplPrivacyUrl'] ?? ''),
        );
    }

    #[\Override]
    public function supportsDenormalization($data, string $type, string|null $format = null, array $context = []): bool
    {
        return BnplExtraConfig::class === $type;
    }

    #[\Override]
    public function getSupportedTypes(string|null $format): array
    {
        return [ BnplExtraConfig::class => false ];
    }
}
