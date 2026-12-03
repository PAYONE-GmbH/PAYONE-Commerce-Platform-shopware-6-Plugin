<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Controller;

use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayDomainAssociation;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentMethod\ApplePayPaymentMethod;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\Struct\ApplePayExtraConfig;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the Apple Pay domain verification file of the sales channel's Apple Pay profile. It is served even while
 * the payment method is inactive, because Apple has to verify the domain before Apple Pay can be switched on.
 */
#[Route(defaults: [ '_routeScope' => [ 'storefront' ] ])]
final class AppleDomainAssociationController extends AbstractController
{
    public function __construct(
        private readonly PaymentProfileResolver $profiles,
        private readonly ApplePayDomainAssociation $association,
    ) {
    }

    #[Route(
        path: ApplePayDomainAssociation::PATH,
        name: 'frontend.pcp.apple_domain_association',
        methods: [ 'GET' ],
    )]
    public function show(SalesChannelContext $context): Response
    {
        $config = $this->profiles->resolveEffectiveConfig(
            ApplePayPaymentMethod::UUID,
            $context->getSalesChannelId(),
            $context->getContext(),
        )?->getExtraConfig();

        $content = $config instanceof ApplePayExtraConfig ? $this->association->content($config) : null;

        if (null === $content) {
            throw new NotFoundHttpException();
        }

        return new Response($content, 200, [
            'Content-Type'           => 'text/plain; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
