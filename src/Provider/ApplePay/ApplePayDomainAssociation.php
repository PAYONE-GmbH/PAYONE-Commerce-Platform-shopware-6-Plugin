<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;

/**
 * Apple verifies a shop domain by fetching the file it handed out for the merchant ID from
 * "/.well-known/apple-developer-merchantid-domain-association.txt". The merchant pastes or uploads it in the
 * Apple Pay payment profile, so it does not have to be copied into the public directory of every domain.
 */
final readonly class ApplePayDomainAssociation
{
    public const PATH = '/.well-known/apple-developer-merchantid-domain-association.txt';

    public const MAX_LENGTH = 65536;

    /**
     * The file as Apple issued it, or null if none is configured. Anything but printable ASCII is refused,
     * because the file is served verbatim from the shop domain.
     */
    public function content(ApplePayExtraConfig $config): string|null
    {
        $content = $config->domainAssociation;

        if ('' === trim($content) || strlen($content) > self::MAX_LENGTH
            || preg_match('/[^\x20-\x7e\t\r\n]/', $content)) {
            return null;
        }

        return $content;
    }
}
