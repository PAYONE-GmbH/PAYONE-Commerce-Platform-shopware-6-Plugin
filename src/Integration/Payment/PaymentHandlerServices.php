<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The shared services of every PCP payment handler, bundled so a provider's handler only has to pass this one
 * object on and can add its own dependencies next to it.
 */
final readonly class PaymentHandlerServices
{
    public function __construct(
        public PaymentOrchestrator $payments,
        public PaymentSettings $settings,
        public StorefrontGuard $guard,
        public RequestStack $requests,
        public LoggerInterface $logger,
    ) {
    }
}
