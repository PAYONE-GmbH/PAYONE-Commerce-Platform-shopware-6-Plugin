<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\PaymentResultDto;

final readonly class CheckoutResultDto
{
    /**
     * @param list<LineItemResultDto> $lineItems
     * @param list<PaymentExecutionResultDto> $paymentExecutions
     * @param list<string> $allowedPaymentActions
     */
    public function __construct(
        public string|null $commerceCaseId,
        public string|null $checkoutId,
        public MoneyDto|null $amount,
        public string|null $checkoutStatus,
        public string|null $paymentStatus,
        public AmountSummaryDto|null $amountSummary,
        public array $lineItems,
        public array $paymentExecutions,
        public array $allowedPaymentActions,
        public PaymentResultDto|null $paymentResult,
        public \DateTimeImmutable|null $createdAt,
    ) {
    }
}
