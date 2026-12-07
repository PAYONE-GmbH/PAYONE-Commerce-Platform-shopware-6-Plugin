<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout;

final readonly class GetCheckoutsRequest
{
    /**
     * @param list<int>|null $includePaymentProductId
     * @param list<string>|null $includeCheckoutStatus
     * @param list<string>|null $includeExtendedCheckoutStatus
     * @param list<string>|null $includePaymentChannel
     */
    public function __construct(
        public string $merchantId,
        public int|null $offset = null,
        public int|null $size = null,
        public \DateTimeImmutable|null $fromDate = null,
        public \DateTimeImmutable|null $toDate = null,
        public int|null $fromCheckoutAmount = null,
        public int|null $toCheckoutAmount = null,
        public int|null $fromOpenAmount = null,
        public int|null $toOpenAmount = null,
        public int|null $fromCollectedAmount = null,
        public int|null $toCollectedAmount = null,
        public int|null $fromCancelledAmount = null,
        public int|null $toCancelledAmount = null,
        public int|null $fromRefundAmount = null,
        public int|null $toRefundAmount = null,
        public int|null $fromChargebackAmount = null,
        public int|null $toChargebackAmount = null,
        public string|null $checkoutId = null,
        public string|null $merchantReference = null,
        public string|null $merchantCustomerId = null,
        public array|null $includePaymentProductId = null,
        public array|null $includeCheckoutStatus = null,
        public array|null $includeExtendedCheckoutStatus = null,
        public array|null $includePaymentChannel = null,
        public string|null $paymentReference = null,
        public string|null $paymentId = null,
        public string|null $firstName = null,
        public string|null $surname = null,
        public string|null $email = null,
        public string|null $phoneNumber = null,
        public string|null $dateOfBirth = null,
        public string|null $companyInformation = null,
        public string|null $terminalId = null,
        public string|null $reportingToken = null,
    ) {
    }
}
