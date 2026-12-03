<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Struct;

interface PluginConfigStructInterface
{
    public function isActive(): bool;

    public function getMinimumLogLevel(): int;

    public function getKeepLogsDays(): int|null;

    public function isUpdateCheck(): bool;

    public function getMerchantId(): string;

    public function getApiKey(): string;

    public function getApiSecret(): string;

    public function getTestApiKey(): string;

    public function getTestApiSecret(): string;

    public function getEnvironment(): string;

    public function getAuthorizationMethod(): string;

    public function isSaveUserEnteredDataToCustomer(): bool;

    public function isSubmitOrderLineItems(): bool;

    public function getStatusAppointed(): string;

    public function getStatusCapture(): string;

    public function getStatusPartialCapture(): string;

    public function getStatusPaid(): string;

    public function getStatusUnderpaid(): string;

    public function getStatusCancelation(): string;

    public function getStatusRefund(): string;

    public function getStatusPartialRefund(): string;

    public function getStatusDebit(): string;

    public function getStatusReminder(): string;

    public function getStatusVauthorization(): string;

    public function getStatusVsettlement(): string;

    public function getStatusTransfer(): string;

    public function getStatusInvoice(): string;

    public function getStatusFailed(): string;
}
