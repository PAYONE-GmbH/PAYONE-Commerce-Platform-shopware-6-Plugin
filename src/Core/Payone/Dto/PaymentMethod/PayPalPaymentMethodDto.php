<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;

final readonly class PayPalPaymentMethodDto implements PaymentMethodDto
{
    public function __construct(
        private int $paymentProductId,
        public AuthorizationMode $authorizationMode,
        public string $returnUrl,
        public bool $addressSelectionAtPayPal = false,
        public bool $javaScriptSdkFlow = false,
        public string|null $fraudNetId = null,
        public string|null $paymentId = null,
        public string|null $paymentProcessingToken = null,
        public string|null $reportingToken = null,
        public CustomerDeviceDto|null $customerDevice = null,
    ) {
    }

    #[\Override]
    public function paymentProductId(): int
    {
        return $this->paymentProductId;
    }
}
