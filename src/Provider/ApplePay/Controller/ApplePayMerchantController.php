<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Controller;

use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Integration\Storefront\StorefrontPaymentAccess;
use PayoneCommercePlatform\Shopware6\Integration\Storefront\StorefrontThrottle;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\AppleMerchantValidator;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentMethod\ApplePayPaymentMethod;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Apple Pay merchant validation for the payment sheet in the storefront.
 */
#[Route(
    defaults: [
        '_routeScope'              => [ 'storefront' ],
        '_loginRequired'           => true,
        '_loginRequiredAllowGuest' => true,
        'XmlHttpRequest'           => true,
    ],
)]
final class ApplePayMerchantController extends AbstractController
{
    public function __construct(
        private readonly StorefrontPaymentAccess $access,
        private readonly AppleMerchantValidator $apple,
        private readonly JsonSerializer $json,
        private readonly StorefrontThrottle $throttle,
    ) {
    }

    #[Route(
        path: '/pcp/apple/merchant',
        name: 'frontend.pcp.apple_merchant',
        methods: [ 'POST' ],
    )]
    public function appleMerchant(Request $request, SalesChannelContext $context): JsonResponse
    {
        $this->access->authorize(
            $request,
            $context,
            ApplePayPaymentMethod::TECHNICAL_NAME,
        );

        if (strlen($request->getContent()) > 4096) {
            return $this->json([ 'error' => 'Invalid request.' ], 400);
        }
        // Each validation holds a worker for an outgoing mTLS call to Apple and writes the key to a temporary file.
        $wait = $this->throttle->retryAfter('apple_merchant', $request, $context->getSalesChannelId());

        if (null !== $wait) {
            return $this->json(
                [ 'error' => 'Please wait before validating again.' ],
                429,
                [ 'Retry-After' => (string) $wait, 'Cache-Control' => 'no-store' ],
            );
        }

        try {
            /** @var mixed $url */
            $url = $this->json->decodeArray($request->getContent(), 8)['validationUrl'] ?? '';

            if (!is_string($url)) {
                throw new \InvalidArgumentException();
            }

            return $this->json(
                $this->apple->validate($url, $context),
                200,
                [ 'Cache-Control' => 'no-store, private' ],
            );
        } catch (\Throwable) {
            return $this->json(
                [ 'error' => 'Apple Pay merchant validation failed.' ],
                400,
                [ 'Cache-Control' => 'no-store' ],
            );
        }
    }
}
