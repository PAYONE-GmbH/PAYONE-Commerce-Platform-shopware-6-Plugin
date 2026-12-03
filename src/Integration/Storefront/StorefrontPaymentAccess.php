<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Storefront;

use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Access check for the storefront endpoints of a provider: a customer with the provider's payment method selected,
 * an active profile and a valid CSRF token.
 */
final readonly class StorefrontPaymentAccess
{
    public function __construct(
        private PaymentSettings $settings,
        private StorefrontGuard $guard,
    ) {
    }

    public function authorize(
        Request $request,
        SalesChannelContext $context,
        string $technicalName,
    ): void {
        if (!$context->getCustomer() || $context->getPaymentMethod()->getTechnicalName() !== $technicalName) {
            throw new AccessDeniedHttpException();
        }
        $this->settings->profile(
            $context->getPaymentMethod()->getId(),
            $context->getSalesChannelId(),
            $context->getContext(),
        );
        $this->guard->verify(
            $request,
            $context->getSalesChannelId(),
            $context->getPaymentMethod()->getId(),
        );
    }
}
