<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Struct;

use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneConfigurationException;

final readonly class PaymentProfileConfigStruct
{
    public function __construct(
        private string $technicalName,
        private bool $active,
        private string $authorizationMethod,
        private bool|null $provideNarrativeText,
        private string $merchantId,
        private string $apiKey,
        #[\SensitiveParameter]
        private string $apiSecret,
        private string $testApiKey,
        #[\SensitiveParameter]
        private string $testApiSecret,
        private string $statusAppointed,
        private string $statusCapture,
        private string $statusPartialCapture,
        private string $statusPaid,
        private string $statusUnderpaid,
        private string $statusCancelation,
        private string $statusRefund,
        private string $statusPartialRefund,
        private string $statusDebit,
        private string $statusReminder,
        private string $statusVauthorization,
        private string $statusVsettlement,
        private string $statusTransfer,
        private string $statusInvoice,
        private string $statusFailed,
        private PcpExtraConfigInterface|null $extraConfig,
    ) {
    }

    /**
     * @psalm-mutation-free
     */
    public function getTechnicalName(): string
    {
        return $this->technicalName;
    }

    /**
     * @psalm-mutation-free
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * @psalm-mutation-free
     */
    public function getAuthorizationMethod(): string
    {
        return $this->authorizationMethod;
    }

    /**
     * @psalm-mutation-free
     */
    public function getProvideNarrativeText(): bool|null
    {
        return $this->provideNarrativeText;
    }

    /**
     * @psalm-mutation-free
     */
    public function getMerchantId(): string
    {
        return $this->merchantId;
    }

    /**
     * @psalm-mutation-free
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * @psalm-mutation-free
     */
    public function getApiSecret(): string
    {
        return $this->apiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    public function getTestApiKey(): string
    {
        return $this->testApiKey;
    }

    /**
     * @psalm-mutation-free
     */
    public function getTestApiSecret(): string
    {
        return $this->testApiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusAppointed(): string
    {
        return $this->statusAppointed;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusCapture(): string
    {
        return $this->statusCapture;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPartialCapture(): string
    {
        return $this->statusPartialCapture;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPaid(): string
    {
        return $this->statusPaid;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusUnderpaid(): string
    {
        return $this->statusUnderpaid;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusCancelation(): string
    {
        return $this->statusCancelation;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusRefund(): string
    {
        return $this->statusRefund;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPartialRefund(): string
    {
        return $this->statusPartialRefund;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusDebit(): string
    {
        return $this->statusDebit;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusReminder(): string
    {
        return $this->statusReminder;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusVauthorization(): string
    {
        return $this->statusVauthorization;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusVsettlement(): string
    {
        return $this->statusVsettlement;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusTransfer(): string
    {
        return $this->statusTransfer;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusInvoice(): string
    {
        return $this->statusInvoice;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusFailed(): string
    {
        return $this->statusFailed;
    }

    /**
     * @psalm-mutation-free
     */
    public function getExtraConfig(): PcpExtraConfigInterface|null
    {
        return $this->extraConfig;
    }

    /**
     * The extra config of the type the payment method declares. Anything else means a broken setup.
     *
     * @template T of PcpExtraConfigInterface
     * @param class-string<T> $class
     * @return T
     * @psalm-mutation-free
     */
    public function requireExtraConfig(string $class): PcpExtraConfigInterface
    {
        if (!$this->extraConfig instanceof $class) {
            throw new PayoneConfigurationException(\sprintf('The %s profile has no %s.', $this->technicalName, $class));
        }

        return $this->extraConfig;
    }
}
