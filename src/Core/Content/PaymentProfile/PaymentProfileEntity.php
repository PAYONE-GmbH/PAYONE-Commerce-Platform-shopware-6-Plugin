<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile;

use PayoneCommercePlatform\Shopware6\Enum\PaymentProfileFieldValue;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

final class PaymentProfileEntity extends Entity
{
    use EntityIdTrait;

    protected string $paymentMethodId = '';

    protected PaymentMethodEntity|null $paymentMethod = null;

    protected string|null $salesChannelId = null;

    protected SalesChannelEntity|null $salesChannel = null;

    protected string $technicalName = '';

    protected bool $active = true;

    protected string $authorizationMethod = PaymentProfileFieldValue::Inherit->value;

    protected bool|null $provideNarrativeText = null;

    protected string $merchantId = PaymentProfileFieldValue::Inherit->value;

    protected string $apiKey = PaymentProfileFieldValue::Inherit->value;

    protected string $apiSecret = PaymentProfileFieldValue::Inherit->value;

    protected string $testApiKey = PaymentProfileFieldValue::Inherit->value;

    protected string $testApiSecret = PaymentProfileFieldValue::Inherit->value;

    protected string $statusAppointed = PaymentProfileFieldValue::Inherit->value;

    protected string $statusCapture = PaymentProfileFieldValue::Inherit->value;

    protected string $statusPartialCapture = PaymentProfileFieldValue::Inherit->value;

    protected string $statusPaid = PaymentProfileFieldValue::Inherit->value;

    protected string $statusUnderpaid = PaymentProfileFieldValue::Inherit->value;

    protected string $statusCancelation = PaymentProfileFieldValue::Inherit->value;

    protected string $statusRefund = PaymentProfileFieldValue::Inherit->value;

    protected string $statusPartialRefund = PaymentProfileFieldValue::Inherit->value;

    protected string $statusDebit = PaymentProfileFieldValue::Inherit->value;

    protected string $statusReminder = PaymentProfileFieldValue::Inherit->value;

    protected string $statusVauthorization = PaymentProfileFieldValue::Inherit->value;

    protected string $statusVsettlement = PaymentProfileFieldValue::Inherit->value;

    protected string $statusTransfer = PaymentProfileFieldValue::Inherit->value;

    protected string $statusInvoice = PaymentProfileFieldValue::Inherit->value;

    protected string $statusFailed = PaymentProfileFieldValue::Inherit->value;

    protected array|null $extraConfig = null;

    #[\Override]
    public function getApiAlias(): string
    {
        return PaymentProfileDefinition::ENTITY_NAME;
    }

    /**
     * @psalm-mutation-free
     */
    public function getPaymentMethodId(): string
    {
        return $this->paymentMethodId;
    }

    public function setPaymentMethodId(string $paymentMethodId): void
    {
        $this->paymentMethodId = $paymentMethodId;
    }

    /**
     * @psalm-mutation-free
     */
    public function getPaymentMethod(): PaymentMethodEntity|null
    {
        return $this->paymentMethod;
    }

    public function setPaymentMethod(PaymentMethodEntity|null $paymentMethod): void
    {
        $this->paymentMethod = $paymentMethod;
    }

    /**
     * @psalm-mutation-free
     */
    public function getSalesChannelId(): string|null
    {
        return $this->salesChannelId;
    }

    public function setSalesChannelId(string|null $salesChannelId): void
    {
        $this->salesChannelId = $salesChannelId;
    }

    /**
     * @psalm-mutation-free
     */
    public function getSalesChannel(): SalesChannelEntity|null
    {
        return $this->salesChannel;
    }

    public function setSalesChannel(SalesChannelEntity|null $salesChannel): void
    {
        $this->salesChannel = $salesChannel;
    }

    /**
     * @psalm-mutation-free
     */
    public function getTechnicalName(): string
    {
        return $this->technicalName;
    }

    public function setTechnicalName(string $technicalName): void
    {
        $this->technicalName = $technicalName;
    }

    /**
     * @psalm-mutation-free
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    /**
     * @psalm-mutation-free
     */
    public function getAuthorizationMethod(): string
    {
        return $this->authorizationMethod;
    }

    public function setAuthorizationMethod(string $authorizationMethod): void
    {
        $this->authorizationMethod = $authorizationMethod;
    }

    /**
     * @psalm-mutation-free
     */
    public function getProvideNarrativeText(): bool|null
    {
        return $this->provideNarrativeText;
    }

    public function setProvideNarrativeText(bool|null $provideNarrativeText): void
    {
        $this->provideNarrativeText = $provideNarrativeText;
    }

    /**
     * @psalm-mutation-free
     */
    public function getMerchantId(): string
    {
        return $this->merchantId;
    }

    public function setMerchantId(string $merchantId): void
    {
        $this->merchantId = $merchantId;
    }

    /**
     * @psalm-mutation-free
     */
    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function setApiKey(string $apiKey): void
    {
        $this->apiKey = $apiKey;
    }

    /**
     * @psalm-mutation-free
     */
    public function getApiSecret(): string
    {
        return $this->apiSecret;
    }

    public function setApiSecret(#[\SensitiveParameter] string $apiSecret): void
    {
        $this->apiSecret = $apiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    public function getTestApiKey(): string
    {
        return $this->testApiKey;
    }

    public function setTestApiKey(string $testApiKey): void
    {
        $this->testApiKey = $testApiKey;
    }

    /**
     * @psalm-mutation-free
     */
    public function getTestApiSecret(): string
    {
        return $this->testApiSecret;
    }

    public function isApiSecretStored(): bool
    {
        return self::ownValue($this->apiSecret);
    }

    public function isTestApiSecretStored(): bool
    {
        return self::ownValue($this->testApiSecret);
    }

    /**
     * The secrets are not ApiAware, so the Admin API drops them; it only gets whether the profile has its own.
     * They are removed here as well, so no other JSON output of the entity contains them.
     *
     * @return array<array-key, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        $data = parent::jsonSerialize();
        unset($data['apiSecret'], $data['testApiSecret']);

        return [
            'apiSecretStored'     => $this->isApiSecretStored(),
            'testApiSecretStored' => $this->isTestApiSecretStored(),
        ] + $data;
    }

    public function setTestApiSecret(#[\SensitiveParameter] string $testApiSecret): void
    {
        $this->testApiSecret = $testApiSecret;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusAppointed(): string
    {
        return $this->statusAppointed;
    }

    public function setStatusAppointed(string $statusAppointed): void
    {
        $this->statusAppointed = $statusAppointed;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusCapture(): string
    {
        return $this->statusCapture;
    }

    public function setStatusCapture(string $statusCapture): void
    {
        $this->statusCapture = $statusCapture;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPartialCapture(): string
    {
        return $this->statusPartialCapture;
    }

    public function setStatusPartialCapture(string $statusPartialCapture): void
    {
        $this->statusPartialCapture = $statusPartialCapture;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPaid(): string
    {
        return $this->statusPaid;
    }

    public function setStatusPaid(string $statusPaid): void
    {
        $this->statusPaid = $statusPaid;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusUnderpaid(): string
    {
        return $this->statusUnderpaid;
    }

    public function setStatusUnderpaid(string $statusUnderpaid): void
    {
        $this->statusUnderpaid = $statusUnderpaid;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusCancelation(): string
    {
        return $this->statusCancelation;
    }

    public function setStatusCancelation(string $statusCancelation): void
    {
        $this->statusCancelation = $statusCancelation;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusRefund(): string
    {
        return $this->statusRefund;
    }

    public function setStatusRefund(string $statusRefund): void
    {
        $this->statusRefund = $statusRefund;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusPartialRefund(): string
    {
        return $this->statusPartialRefund;
    }

    public function setStatusPartialRefund(string $statusPartialRefund): void
    {
        $this->statusPartialRefund = $statusPartialRefund;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusDebit(): string
    {
        return $this->statusDebit;
    }

    public function setStatusDebit(string $statusDebit): void
    {
        $this->statusDebit = $statusDebit;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusReminder(): string
    {
        return $this->statusReminder;
    }

    public function setStatusReminder(string $statusReminder): void
    {
        $this->statusReminder = $statusReminder;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusVauthorization(): string
    {
        return $this->statusVauthorization;
    }

    public function setStatusVauthorization(string $statusVauthorization): void
    {
        $this->statusVauthorization = $statusVauthorization;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusVsettlement(): string
    {
        return $this->statusVsettlement;
    }

    public function setStatusVsettlement(string $statusVsettlement): void
    {
        $this->statusVsettlement = $statusVsettlement;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusTransfer(): string
    {
        return $this->statusTransfer;
    }

    public function setStatusTransfer(string $statusTransfer): void
    {
        $this->statusTransfer = $statusTransfer;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusInvoice(): string
    {
        return $this->statusInvoice;
    }

    public function setStatusInvoice(string $statusInvoice): void
    {
        $this->statusInvoice = $statusInvoice;
    }

    /**
     * @psalm-mutation-free
     */
    public function getStatusFailed(): string
    {
        return $this->statusFailed;
    }

    public function setStatusFailed(string $statusFailed): void
    {
        $this->statusFailed = $statusFailed;
    }

    /**
     * @psalm-mutation-free
     */
    public function getExtraConfig(): array|null
    {
        return $this->extraConfig;
    }

    public function setExtraConfig(array|null $extraConfig): void
    {
        $this->extraConfig = $extraConfig;
    }

    private static function ownValue(string $value): bool
    {
        return '' !== $value && PaymentProfileFieldValue::Inherit->value !== $value;
    }
}
