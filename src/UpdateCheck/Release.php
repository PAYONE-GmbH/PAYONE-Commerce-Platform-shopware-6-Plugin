<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\UpdateCheck;

/**
 * A stable plugin version as Packagist lists it.
 */
final readonly class Release
{
    public function __construct(
        public string $version,
        public string $reference,
        public string $shopwareConstraint,
    ) {
    }
}
