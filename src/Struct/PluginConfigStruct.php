<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Struct;

use Monolog\Level;

final readonly class PluginConfigStruct implements PluginConfigStructInterface
{
    public function __construct(
        private bool $active = false,
        private int $minimumLogLevel = Level::Debug->value,
        private int|null $keepLogsDays = null,
        private bool $updateCheck = true,
        private string $merchantId = '',
        private string $apiKey = '',
        #[\SensitiveParameter]
        private string $apiSecret = '',
        private string $testApiKey = '',
        #[\SensitiveParameter]
        private string $testApiSecret = '',
        private string $environment = 'test',
        private string $authorizationMethod = 'preauthorization',
        private bool $saveUserEnteredDataToCustomer = false,
        private bool $submitOrderLineItems = false,
        private string $statusAppointed = 'reopen',
        private string $statusCapture = 'paid',
        private string $statusPartialCapture = 'paid_partially',
        private string $statusPaid = 'paid',
        private string $statusUnderpaid = 'paid_partially',
        private string $statusCancelation = 'cancel',
        private string $statusRefund = 'refund',
        private string $statusPartialRefund = 'refund_partially',
        private string $statusDebit = 'paid',
        private string $statusReminder = 'remind',
        private string $statusVauthorization = '',
        private string $statusVsettlement = '',
        private string $statusTransfer = 'cancel',
        private string $statusInvoice = 'paid',
        private string $statusFailed = 'cancel',
    ) {
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getMinimumLogLevel(): int
    {
        return $this->minimumLogLevel;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getKeepLogsDays(): int|null
    {
        return $this->keepLogsDays;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function isUpdateCheck(): bool
    {
        return $this->updateCheck;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getMerchantId(): string
    {
        return $this->merchantId;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getApiSecret(): string
    {
        return $this->apiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getTestApiKey(): string
    {
        return $this->testApiKey;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getTestApiSecret(): string
    {
        return $this->testApiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getEnvironment(): string
    {
        return $this->environment;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getAuthorizationMethod(): string
    {
        return $this->authorizationMethod;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function isSaveUserEnteredDataToCustomer(): bool
    {
        return $this->saveUserEnteredDataToCustomer;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function isSubmitOrderLineItems(): bool
    {
        return $this->submitOrderLineItems;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusAppointed(): string
    {
        return $this->statusAppointed;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusCapture(): string
    {
        return $this->statusCapture;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusPartialCapture(): string
    {
        return $this->statusPartialCapture;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusPaid(): string
    {
        return $this->statusPaid;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusUnderpaid(): string
    {
        return $this->statusUnderpaid;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusCancelation(): string
    {
        return $this->statusCancelation;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusRefund(): string
    {
        return $this->statusRefund;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusPartialRefund(): string
    {
        return $this->statusPartialRefund;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusDebit(): string
    {
        return $this->statusDebit;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusReminder(): string
    {
        return $this->statusReminder;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusVauthorization(): string
    {
        return $this->statusVauthorization;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusVsettlement(): string
    {
        return $this->statusVsettlement;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusTransfer(): string
    {
        return $this->statusTransfer;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusInvoice(): string
    {
        return $this->statusInvoice;
    }

    /**
     * @psalm-mutation-free
     */
    #[\Override]
    public function getStatusFailed(): string
    {
        return $this->statusFailed;
    }
}
