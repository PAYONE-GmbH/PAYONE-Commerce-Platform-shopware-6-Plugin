<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\Environment;
use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneApiException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\CreateCommerceCaseRequest;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Security\StorefrontGuard;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 * @psalm-import-type Snapshot from CheckoutSnapshot
 */
final readonly class PaymentOrchestrator
{
    public function __construct(
        private TransactionStore $store,
        private OrderSnapshotBuilder $orders,
        private PaymentSettings $settings,
        private PaymentGatewayProvider $gateways,
        private CheckoutSynchronizer $checkouts,
        private ApiAudit $audit,
        private TransactionStateSynchronizer $states,
        private StorefrontGuard $guard,
        private RouterInterface $router,
    ) {
    }

    /**
     * @param array<string, string> $input
     * @param AbstractPcpPaymentHandler $handler builds the provider's PAYONE payment method
     */
    public function pay(
        string $id,
        string $returnUrl,
        array $input,
        Request $request,
        Context $context,
        AbstractPcpPaymentHandler $handler,
    ): string|null {
        $transaction = $this->orders->load($id, $context);
        $order       = $transaction->getOrder() ?? throw new \RuntimeException('Missing order.');
        $this->guard->verify(
            $request,
            $order->getSalesChannelId(),
            $transaction->getPaymentMethodId(),
            $input['csrf'] ?? null,
        );
        unset($input['csrf']);
        $profile = $this->settings->profile(
            $transaction->getPaymentMethodId(),
            $order->getSalesChannelId(),
            $context,
        );
        // An existing attempt stays in its environment, a new attempt (first or retry) uses the configured one.
        $configured  = $this->settings->environment($order->getSalesChannelId())->value;
        $environment = $this->store->get($id)['environment'] ?? $configured;

        if (in_array(Environment::Live->value, [ $environment, $configured ], true) && !str_starts_with($returnUrl, 'https://')) {
            throw new \InvalidArgumentException('Live payment return URL requires HTTPS.');
        }
        $referenceBase = MerchantReference::base(
            $id,
            $this->settings->merchantReferencePrefix($order->getSalesChannelId()),
            $order->getOrderNumber(),
        );
        $this->store->ensure(
            $id,
            [
                'order_id'          => $order->getId(),
                'sales_channel_id'  => $order->getSalesChannelId(),
                'payment_method_id' => $transaction->getPaymentMethodId(),
                'merchant_id'       => $profile->getMerchantId(),
                'environment'       => $environment,
                'technical_name'    => $profile->getTechnicalName(),
                'amount'            => MinorUnits::fromFloat($transaction->getAmount()->getTotalPrice()),
                'currency'          => $order->getCurrency()?->getIsoCode() ?? throw new \RuntimeException('Missing currency.'),
            ],
            $referenceBase,
        );

        return $this->store->locked(
            $id,
            /** @param TransactionRecord $record */
            function (array $record) use ($transaction, $order, $profile, $input, $request, $returnUrl, $context, $handler, $configured, $referenceBase): string|null {
                $gateway = $this->gateways->forTransaction($record, $context);

                // pay() for a failed attempt means Shopware reopened the transaction for a retry.
                if (in_array($record['state'], [ 'failed', 'rejected', 'cancelled' ], true)) {
                    // A restart drops the old attempt's PAYONE ids. Confirm with PAYONE first that it really failed,
                    // otherwise a late success could no longer be matched and the customer would pay twice.
                    $this->checkouts->refresh($record, $gateway, $context);
                    $record = $this->store->require($record['order_transaction_id']);

                    if (in_array($record['state'], [ 'failed', 'rejected', 'cancelled' ], true)) {
                        // Otherwise a retry after the switch to live would still run against PAYONE's test system.
                        $record  = $this->store->restart($record['order_transaction_id'], $configured, $referenceBase);
                        $gateway = $this->gateways->forTransaction($record, $context);
                    }
                }

                if ('new' !== $record['state']) {
                    $this->checkouts->refresh($record, $gateway, $context);

                    return $this->store->require($record['order_transaction_id'])['redirect_url'];
                }
                $this->store->assertCanStart($record);
                $handler->assertAvailableFor($order, $profile);
                $returnToken = $this->store->issueReturnToken(
                    $record['order_transaction_id'],
                    $returnUrl,
                    $this->settings->returnWindow($record['sales_channel_id']),
                );
                $method = $handler->buildPaymentMethod(new PaymentMethodContext(
                    $profile,
                    $input,
                    $request,
                    $this->router->generate(
                        'frontend.pcp.return',
                        ['token' => $returnToken],
                        UrlGeneratorInterface::ABSOLUTE_URL,
                    ),
                    // Mandate reference: unique per attempt like the merchant reference, see MerchantReference::mandate().
                    MerchantReference::mandate($record['merchant_reference']),
                    Environment::tryFrom($record['environment']),
                ));
                $create = $this->orders->build(
                    $transaction,
                    $record['merchant_id'],
                    $record['merchant_reference'],
                    $method,
                    $input,
                );
                // Persist before sending. A crash/timeout is recovered by merchant reference, never by replaying POST.
                $requestedCheckout = $create->checkout ?? throw new \LogicException('Missing checkout input.');
                $requestedItems    = array_map(
                    static fn (LineItemDto $item): array => [
                        'id'            => $item->localId,
                        'productNumber' => $item->productNumber,
                        'label'         => $item->label,
                        'unitPrice'     => $item->unitPrice,
                        'quantity'      => $item->quantity,
                        'type'          => $item->type->value,
                    ],
                    $requestedCheckout->lineItems,
                );
                $this->store->update(
                    $record['order_transaction_id'],
                    [
                        'state'        => 'creating',
                        'snapshot'     => [ 'requestedItems' => $requestedItems ],
                        'next_sync_at' => TransactionStore::now(),
                    ],
                );

                try {
                    $result = $this->audit->call(
                        'commerce_case.create',
                        $create,
                        static fn (CreateCommerceCaseRequest $request) => $gateway->commerceCase()->create($request),
                        $this->logContext($record),
                    );
                    $checkout = $result->checkouts[0] ?? null;

                    if (null === $result->commerceCaseId || '' === $result->commerceCaseId || null === $checkout
                        || null === $checkout->checkoutId
                        || '' === $checkout->checkoutId) {
                        throw new \RuntimeException('PAYONE creation returned no checkout identifier.');
                    }
                    $this->store->update(
                        $record['order_transaction_id'],
                        [
                            'commerce_case_id' => $result->commerceCaseId,
                            'checkout_id'      => $checkout->checkoutId,
                            'state'            => 'pending',
                        ],
                    );
                    $this->checkouts->save(
                        $this->store->require($record['order_transaction_id']),
                        $checkout,
                        $context,
                    );
                    $payPalOrderId = $checkout->paymentResult?->payPalTransactionId;

                    if ($handler->approvesInStorefront($method) && null !== $payPalOrderId && '' !== $payPalOrderId) {
                        // The customer approves on the shop's own page; kept as redirect so a repeated pay() returns there.
                        $approval = $this->router->generate(
                            'frontend.pcp.paypal.approve',
                            ['token' => $returnToken],
                            UrlGeneratorInterface::ABSOLUTE_URL,
                        );
                        $this->store->update($record['order_transaction_id'], [ 'redirect_url' => $approval ]);

                        return $approval;
                    }

                    return $checkout->paymentResult?->merchantAction?->redirectUrl;
                } catch (\Throwable $error) {
                    $saved = $this->store->require($record['order_transaction_id']);

                    if (null !== $saved['checkout_id']) {
                        $this->store->update($record['order_transaction_id'], [ 'next_sync_at' => TransactionStore::now() ]);

                        throw $error;
                    }
                    $definitive = $error instanceof PayoneApiException && $error->getStatusCode() >= 400
                        && $error->getStatusCode() < 500
                        && !in_array(
                            $error->getStatusCode(),
                            [
                            408,
                            409,
                            429,
                        ],
                            true,
                        );
                    $this->store->update(
                        $record['order_transaction_id'],
                        [
                            'state'        => $definitive ? 'rejected' : 'unknown',
                            'next_sync_at' => $definitive ? null : TransactionStore::now(),
                        ],
                    );

                    if (!$definitive) {
                        $this->states->apply(
                            $record,
                            [],
                            $context,
                        );
                    }

                    throw $error;
                }
            },
        );
    }

    public function closeReturnWindow(string $id): void
    {
        $this->store->closeReturnWindow($id);
    }

    public function isPendingOrSettled(string $id): bool
    {
        return in_array(
            $this->store->get($id)['state'] ?? '',
            [
                'creating',
                'unknown',
                'pending',
                'authorized',
                'paid',
                'paid_partially',
                'refunded',
                'refunded_partially',
                'chargeback',
            ],
            true,
        );
    }

    /**
     * @return TransactionRecord
     */
    public function finalize(string $id, Context $context): array
    {
        // Allow the independently handled webhook a bounded 500 ms to arrive.
        $deadline = hrtime(true) + 500000000;

        do {
            $record = $this->store->get($id) ?? throw new \RuntimeException('Unknown PAYONE transaction.');

            if (null !== $record['last_webhook_at'] && empty($record['snapshot']['needsRefresh'])
                && !in_array(
                    $record['state'],
                    [
                    'new',
                    'creating',
                    'pending',
                    'unknown',
                ],
                    true,
                )) {
                return $record;
            }
            usleep(50000);
        } while (hrtime(true) < $deadline);

        return $this->refresh($id, $context);
    }

    /**
     * @return TransactionRecord
     */
    public function refresh(string $id, Context $context): array
    {
        return $this->store->locked(
            $id,
            /** @param TransactionRecord $record */
            function (array $record) use ($context): array {
                $this->checkouts->refresh(
                    $record,
                    $this->gateways->forTransaction($record, $context),
                    $context,
                );

                return $this->store->require($record['order_transaction_id']);
            },
        );
    }

    /**
     * @param TransactionRecord $record
     */
    public function gateway(array $record, Context $context): PayoneGatewayFactoryInterface
    {
        return $this->gateways->forTransaction($record, $context);
    }

    /**
     * @param TransactionRecord $record
     */
    public function saveCheckout(
        array $record,
        CheckoutResultDto $checkout,
        Context $context,
    ): void {
        $this->checkouts->save($record, $checkout, $context);
    }

    /**
     * @param TransactionRecord $record
     * @return array<string, string>
     */
    public function logContext(array $record): array
    {
        return $this->gateways->logContext($record);
    }
}
