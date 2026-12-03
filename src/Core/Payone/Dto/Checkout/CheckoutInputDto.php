<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;

final readonly class CheckoutInputDto
{
    /** @param list<LineItemDto> $lineItems */
    public function __construct(
        public string|null $merchantReference = null,
        public string|null $merchantShopReference = null,
        public MoneyDto|null $amount = null,
        public AddressDto|null $shippingAddress = null,
        public array $lineItems = [],
        public bool $autoExecuteOrder = false,
        public TransactionReferenceDto|null $orderReference = null,
        public PaymentMethodDto|null $paymentMethod = null,
        public \DateTimeImmutable|null $createdAt = null,
    ) {
    }
}
