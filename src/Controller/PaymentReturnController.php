<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Short return URL handed to PAYONE. Redirects the customer to Shopware's finalize URL, which is too long for PAYONE.
 * The target is only ever read from the database, so this cannot be used as an open redirect.
 */
#[Route(defaults: [ '_routeScope' => [ 'storefront' ] ])]
final class PaymentReturnController extends AbstractController
{
    public function __construct(
        private readonly TransactionStore $store,
    ) {
    }

    #[Route(
        path: '/pcp/return/{token}',
        name: 'frontend.pcp.return',
        requirements: [ 'token' => '[a-f0-9]{32}' ],
        methods: [ 'GET' ],
    )]
    public function return(string $token): RedirectResponse
    {
        $url = $this->store->returnUrl($token) ?? throw new NotFoundHttpException();

        return new RedirectResponse($url);
    }
}
