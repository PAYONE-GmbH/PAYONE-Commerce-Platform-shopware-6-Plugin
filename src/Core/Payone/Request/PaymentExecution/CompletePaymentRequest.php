<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\PaymentExecution;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CompletePaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\AddressDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\MoneyDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\TransactionReferenceDto;

final readonly class CompletePaymentRequest
{
    /** @param list<LineItemDto> $lineItems */
    public function __construct(
        public string $merchantId,
        public string $commerceCaseId,
        public string $checkoutId,
        public string $paymentExecutionId,
        public CompletePaymentMethodDto|null $paymentMethod = null,
        public TransactionReferenceDto|null $orderReference = null,
        public MoneyDto|null $orderAmount = null,
        public CustomerDto|null $customer = null,
        public AddressDto|null $shippingAddress = null,
        public array $lineItems = [],
        public CustomerDeviceDto|null $device = null,
        public bool|null $requiresApproval = null,
    ) {
    }
}
