<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\CustomerDeviceDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\AuthorizationMode;

final readonly class MobilePaymentMethodDto implements PaymentMethodDto
{
    public function __construct(
        private int $paymentProductId,
        public AuthorizationMode $authorizationMode,
        public string|null $encryptedPaymentData = null,
        public string|null $publicKeyHash = null,
        public string|null $ephemeralKey = null,
        public CustomerDeviceDto|null $customerDevice = null,
        public string|null $returnUrl = null,
        public ApplePayTokenDto|null $applePayToken = null,
    ) {
    }

    #[\Override]
    public function paymentProductId(): int
    {
        return $this->paymentProductId;
    }
}
