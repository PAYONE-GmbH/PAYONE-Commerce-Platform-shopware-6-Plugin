<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use Psr\Container\ContainerInterface;

/**
 * Finds the PCP payment handler of a payment method, for code outside Shopware's payment flow.
 */
final readonly class PaymentHandlerLocator
{
    /**
     * @param ContainerInterface $handlers the PCP payment handlers by class name
     */
    public function __construct(
        private PcpPaymentMethodRegistry $methods,
        private ContainerInterface $handlers,
    ) {
    }

    public function forTechnicalName(string $technicalName): AbstractPcpPaymentHandler|null
    {
        $class = $this->methods->getByTechnicalName($technicalName)?->getPaymentHandlerClassName();

        if (null === $class || !$this->handlers->has($class)) {
            return null;
        }
        /** @var mixed $handler */
        $handler = $this->handlers->get($class);

        return $handler instanceof AbstractPcpPaymentHandler ? $handler : null;
    }
}
