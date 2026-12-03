<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Card\Controller;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Authentication\GetAuthenticationTokensRequest;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentSettings;
use PayoneCommercePlatform\Shopware6\Integration\Storefront\StorefrontPaymentAccess;
use PayoneCommercePlatform\Shopware6\Integration\Storefront\StorefrontThrottle;
use PayoneCommercePlatform\Shopware6\Provider\Card\PaymentMethod\CardPaymentMethod;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Issues the PAYONE token the hosted card form needs to load.
 */
#[Route(
    defaults: [
        '_routeScope'              => [ 'storefront' ],
        '_loginRequired'           => true,
        '_loginRequiredAllowGuest' => true,
        'XmlHttpRequest'           => true,
    ],
)]
final class CardTokenController extends AbstractController
{
    public function __construct(
        private readonly StorefrontPaymentAccess $access,
        private readonly PaymentSettings $settings,
        private readonly PayoneGatewayFactoryInterface $gateways,
        private readonly ApiAudit $audit,
        private readonly StorefrontThrottle $throttle,
    ) {
    }

    #[Route(
        path: '/pcp/token',
        name: 'frontend.pcp.token',
        methods: [ 'POST' ],
    )]
    public function token(Request $request, SalesChannelContext $context): JsonResponse
    {
        $this->access->authorize(
            $request,
            $context,
            CardPaymentMethod::TECHNICAL_NAME,
        );
        $wait = $this->throttle->retryAfter('token', $request, $context->getSalesChannelId());

        if (null !== $wait) {
            return $this->json(
                [ 'error' => 'Please wait before requesting another token.' ],
                429,
                [ 'Retry-After' => (string) $wait ],
            );
        }
        $profile = $this->settings->profile(
            $context->getPaymentMethod()->getId(),
            $context->getSalesChannelId(),
            $context->getContext(),
        );

        try {
            $gateway = $this->gateways->forCredentials(
                $this->settings->credentials($profile, $this->settings->environment($context->getSalesChannelId())),
            );
            $input = new GetAuthenticationTokensRequest($profile->getMerchantId());
            $token = $this->audit->call(
                'authentication.token',
                $input,
                static fn (GetAuthenticationTokensRequest $request) => $gateway->authentication()->createToken($request),
                [
                    'sales_channel_id'  => $context->getSalesChannelId(),
                    'payment_method_id' => $context->getPaymentMethod()->getId(),
                ],
            );

            if (in_array(
                $token->token,
                [
                    null,
                    '',
                    '0',
                ],
                true,
            )) {
                throw new \RuntimeException('Empty token.');
            }

            return $this->json(
                [ 'token' => $token->token, 'expiresAt' => $token->expiresAt?->format(DATE_ATOM) ],
                200,
                [ 'Cache-Control' => 'no-store, private' ],
            );
        } catch (\Throwable) {
            return $this->json(
                [ 'error' => 'Payment form is temporarily unavailable.' ],
                503,
                [ 'Cache-Control' => 'no-store' ],
            );
        }
    }
}
