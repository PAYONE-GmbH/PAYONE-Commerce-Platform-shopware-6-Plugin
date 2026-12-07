<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class TransactionReferenceDto
{
    public function __construct(
        public string $merchantReference,
        public string|null $descriptor = null,
        public string|null $merchantParameters = null,
    ) {
    }
}
