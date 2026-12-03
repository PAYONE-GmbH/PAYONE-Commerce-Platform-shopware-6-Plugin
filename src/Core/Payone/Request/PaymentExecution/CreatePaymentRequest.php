<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\FundSplitDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;

final readonly class CreatePaymentRequest
{
    /** @param list<LineItemDto> $lineItems */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public TransactionReferenceDto $paymentReference,
        public PaymentMethodDto|null $paymentMethod = null,
        public MoneyDto|null $amount = null,
        public array $lineItems = [],
        public FundSplitDto|null $fundSplit = null,
    ) {
    }
}
