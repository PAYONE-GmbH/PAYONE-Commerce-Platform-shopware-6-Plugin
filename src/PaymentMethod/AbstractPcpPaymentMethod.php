<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\PaymentMethod;

use PayoneCommercePlatform\Shopware6\Struct\PcpExtraConfigInterface;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AbstractPaymentHandler;

abstract class AbstractPcpPaymentMethod implements PcpPaymentMethodInterface
{
    /**
     * @param class-string<AbstractPaymentHandler>                     $paymentHandlerClassName
     * @param array<string, array{name: string, description: string}> $translations
     * @param array<string, mixed>|null                                $defaultExtraConfig
     * @param class-string<PcpExtraConfigInterface>|null                $extraConfigClass
     */
    public function __construct(
        private readonly string $paymentHandlerClassName,
        private readonly array $translations,
        private readonly int $position,
        private readonly array|null $defaultExtraConfig = null,
        private readonly string|null $extraConfigClass = null,
        private readonly bool $afterOrderEnabled = false,
        private readonly bool $pausable = false,
    ) {
    }

    #[\Override]
    final public function isPausable(): bool
    {
        return $this->pausable;
    }

    #[\Override]
    final public function getPaymentHandlerClassName(): string
    {
        return $this->paymentHandlerClassName;
    }

    #[\Override]
    final public function getTranslations(): array
    {
        return $this->translations;
    }

    #[\Override]
    final public function getPosition(): int
    {
        return $this->position;
    }

    #[\Override]
    final public function isAfterOrderEnabled(): bool
    {
        return $this->afterOrderEnabled;
    }

    #[\Override]
    final public function getDefaultExtraConfig(): array|null
    {
        return $this->defaultExtraConfig;
    }

    #[\Override]
    final public function getExtraConfigClass(): string|null
    {
        return $this->extraConfigClass;
    }
}
