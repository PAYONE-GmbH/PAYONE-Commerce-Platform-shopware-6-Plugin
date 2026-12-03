<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common;

final readonly class PaymentEventDto
{
    public function __construct(
        public string|null $paymentEventId,
        public \DateTimeImmutable|null $createdAt,
        public string|null $type,
        public MoneyDto|null $amount,
        public string|null $paymentStatus,
        public string|null $cancellationReason,
        public string|null $returnReason,
        public string|null $merchantReference,
    ) {
    }
}
