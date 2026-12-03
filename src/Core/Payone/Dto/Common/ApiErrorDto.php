<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class ApiErrorDto
{
    public function __construct(
        public string $errorCode,
        public string|null $category,
        public int|null $httpStatusCode,
        public string|null $id,
        public string|null $message,
        public string|null $propertyName,
    ) {
    }
}
