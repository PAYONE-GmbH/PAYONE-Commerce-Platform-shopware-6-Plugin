<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\Log;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

final class PayoneCommercePlatformLogEntity extends Entity
{
    use EntityIdTrait;

    final public const CHANNEL_PAYONE_COMMERCE_PLATFORM = 'payone_commerce_platform';

    protected string $message = '';

    protected int $level = 0;

    protected string $channel = self::CHANNEL_PAYONE_COMMERCE_PLATFORM;

    protected string|null $environment = null;

    protected string $type = 'general';

    protected array|null $context = null;

    protected array|null $extra = null;

    protected string|null $paymentMethodId = null;

    protected PaymentMethodEntity|null $paymentMethod = null;

    protected string|null $orderId = null;

    protected OrderEntity|null $order = null;

    protected string $processId = '';

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    /**
     * @psalm-mutation-free
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): void
    {
        $this->message = $message;
    }

    /**
     * @psalm-mutation-free
     */
    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): void
    {
        $this->level = $level;
    }

    /**
     * @psalm-mutation-free
     */
    public function getChannel(): string
    {
        return $this->channel;
    }

    public function setChannel(string $channel): void
    {
        $this->channel = $channel;
    }

    /**
     * @psalm-mutation-free
     */
    public function getEnvironment(): string|null
    {
        return $this->environment;
    }

    public function setEnvironment(string|null $environment): void
    {
        $this->environment = $environment;
    }

    /**
     * @psalm-mutation-free
     */
    public function getContext(): array|null
    {
        return $this->context;
    }

    public function setContext(array|null $context): void
    {
        $this->context = $context;
    }

    /**
     * @psalm-mutation-free
     */
    public function getExtra(): array|null
    {
        return $this->extra;
    }

    public function setExtra(array|null $extra): void
    {
        $this->extra = $extra;
    }

    /**
     * @psalm-mutation-free
     */
    public function getPaymentMethodId(): string|null
    {
        return $this->paymentMethodId;
    }

    public function setPaymentMethodId(string|null $paymentMethodId): void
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
    public function getOrderId(): string|null
    {
        return $this->orderId;
    }

    public function setOrderId(string|null $orderId): void
    {
        $this->orderId = $orderId;
    }

    /**
     * @psalm-mutation-free
     */
    public function getOrder(): OrderEntity|null
    {
        return $this->order;
    }

    public function setOrder(OrderEntity|null $order): void
    {
        $this->order = $order;
    }

    /**
     * @psalm-mutation-free
     */
    public function getProcessId(): string
    {
        return $this->processId;
    }

    public function setProcessId(string $processId): void
    {
        $this->processId = $processId;
    }
}
