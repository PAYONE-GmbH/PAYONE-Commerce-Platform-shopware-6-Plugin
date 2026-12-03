<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\OrderManagement;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\QuantityItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\OperationType;

final readonly class CreateOrderRequest
{
    /** @param list<QuantityItemDto> $items */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public OperationType $type,
        public TransactionReferenceDto $reference,
        public PaymentMethodDto $paymentMethod,
        public array $items = [],
    ) {
    }
}
