<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentExecution;

final readonly class PausePaymentResultDto
{
    public function __construct(
        public string|null $status,
    ) {
    }
}
