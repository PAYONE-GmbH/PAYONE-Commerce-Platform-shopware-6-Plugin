<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\Integration\Webhook\WebhookProcessor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

// PAYONE cannot authenticate against the Admin API, the HMAC signature is checked by the WebhookProcessor instead.
#[Route(defaults: [ '_routeScope' => [ 'api' ], 'auth_required' => false ])]
final class WebhookController extends AbstractController
{
    public function __construct(
        private readonly WebhookProcessor $processor,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/webhook',
        name: 'api.action.payone_commerce_platform.webhook',
        methods: [ 'POST' ],
    )]
    public function receive(Request $request): Response
    {
        try {
            $this->processor->process(
                $request->getContent(),
                $request->headers->get('x-gcs-keyid') ?? '',
                $request->headers->get('x-gcs-signature') ?? '',
            );

            return new Response('', 204);
        } catch (NotEncodableValueException|NotNormalizableValueException|\InvalidArgumentException $error) {
            return new Response(
                'Invalid webhook.',
                in_array(
                    $error->getCode(),
                    [
                        400,
                        401,
                        409,
                        413,
                    ],
                    true,
                ) ? $error->getCode() : 400,
            );
        } catch (\Throwable) {
            return new Response(
                'Webhook processing is temporarily unavailable.',
                503,
                [ 'Retry-After' => '2' ],
            );
        }
    }
}
