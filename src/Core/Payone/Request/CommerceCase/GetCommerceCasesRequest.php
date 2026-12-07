<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase;

final readonly class GetCommerceCasesRequest
{
    /**
     * @param list<string>|null $includeCheckoutStatus
     * @param list<string>|null $includePaymentChannel
     */
    public function __construct(
        public string $merchantId,
        public int|null $offset = null,
        public int|null $size = null,
        public \DateTimeImmutable|null $fromDate = null,
        public \DateTimeImmutable|null $toDate = null,
        public string|null $commerceCaseId = null,
        public string|null $merchantReference = null,
        public string|null $merchantCustomerId = null,
        public array|null $includeCheckoutStatus = null,
        public array|null $includePaymentChannel = null,
    ) {
    }
}
