<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemPatchDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;

final readonly class UpdateCheckoutRequest
{
    /** @param list<LineItemPatchDto> $lineItems */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public MoneyDto|null $amount = null,
        public string|null $merchantReference = null,
        public string|null $merchantShopReference = null,
        public AddressDto|null $shippingAddress = null,
        public array $lineItems = [],
        public PaymentMethodDto|null $paymentMethod = null,
        public TransactionReferenceDto|null $paymentReference = null,
    ) {
    }
}
