<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\Integration\Payment\OrderSnapshotBuilder;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    defaults: [
        '_routeScope'              => [ 'storefront' ],
        '_loginRequired'           => true,
        '_loginRequiredAllowGuest' => true,
        'XmlHttpRequest'           => true,
    ],
)]
final class StorefrontPaymentController extends AbstractController
{
    public function __construct(
        private readonly TransactionStore $store,
        private readonly OrderSnapshotBuilder $orders,
    ) {
    }

    #[Route(
        path: '/pcp/status/{transactionId}',
        name: 'frontend.pcp.status',
        methods: [ 'GET' ],
    )]
    public function status(
        string $transactionId,
        Request $request,
        SalesChannelContext $context,
    ): JsonResponse {
        if (!Uuid::isValid($transactionId)) {
            throw new AccessDeniedHttpException();
        }
        $record = $this->store->get($transactionId);

        if (null === $record || $record['sales_channel_id'] !== $context->getSalesChannelId()) {
            throw new AccessDeniedHttpException();
        }
        try {
            $transaction = $this->orders->load($transactionId, $context->getContext());
        } catch (\RuntimeException) {
            // A record whose order is gone answers like a foreign one.
            throw new AccessDeniedHttpException();
        }
        $customer = $context->getCustomer();
        $order    = $transaction->getOrder() ?? throw new AccessDeniedHttpException();

        if (null === $customer || $order->getOrderCustomer()?->getCustomerId() !== $customer->getId()) {
            throw new AccessDeniedHttpException();
        }

        // Read-only polling never creates a payment and uses the shared reconciliation schedule.
        return $this->json(
            [ 'state' => $record['state'] ],
            200,
            [ 'Cache-Control' => 'no-store, private' ],
        );
    }
}
