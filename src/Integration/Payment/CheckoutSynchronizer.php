<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Contract\PayoneGatewayFactoryInterface;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\CommerceCase\GetCommerceCasesRequest;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\OperationReconciler;
use PayoneCommercePlatform\Shopware6\Integration\Aftersales\PickupStateSynchronizer;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\OperationStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Shopware\Core\Framework\Context;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
final readonly class CheckoutSynchronizer
{
    public function __construct(
        private TransactionStore $transactions,
        private OperationStore $operations,
        private ApiAudit $audit,
        private PaymentGatewayProvider $gateways,
        private TransactionStateSynchronizer $states,
        private PickupStateSynchronizer $pickup,
        private OperationReconciler $operationReconciler,
    ) {
    }

    /** @param TransactionRecord $record */
    public function refresh(
        array $record,
        PayoneGatewayFactoryInterface $gateway,
        Context $context,
    ): void {
        if (null === $record['checkout_id']) {
            if ('rejected' === $record['state']) {
                return;
            }

            $record = $this->recoverCheckout($record, $gateway);
        }

        $query = new GetCheckoutRequest(
            $record['merchant_id'],
            $record['commerce_case_id'] ?? throw new \RuntimeException('Missing PAYONE commerce case.'),
            $record['checkout_id'] ?? throw new \RuntimeException('Missing PAYONE checkout.'),
        );
        $checkout = $this->audit->call(
            'checkout.get',
            $query,
            static fn (GetCheckoutRequest $request) => $gateway->checkout()->get($request),
            $this->gateways->logContext($record),
        );
        $this->save($record, $checkout, $context);
    }

    /** @param TransactionRecord $record */
    public function save(array $record, CheckoutResultDto $checkout, Context $context): void
    {
        $checkout = CheckoutBinding::bind($checkout, $record['snapshot']);
        $snapshot = CheckoutSnapshot::fromDto($checkout);

        if (isset($record['snapshot']['requestedItems'])) {
            $snapshot['requestedItems'] = $record['snapshot']['requestedItems'];
        }
        // Only the creation response carries the PayPal order ID of the JavaScript SDK flow; keep it for the button.
        $payPalOrderId = $checkout->paymentResult?->payPalTransactionId ?? $record['snapshot']['payPalOrderId'] ?? null;

        if (null !== $payPalOrderId && '' !== $payPalOrderId) {
            $snapshot['payPalOrderId'] = $payPalOrderId;
        }
        // PAYONE's state as of now: webhooks created before this are outdated (see WebhookProcessor).
        $snapshot['syncedAt'] = TransactionStore::now();

        $this->assertCheckoutMatchesTransaction($record, $snapshot);
        $state    = CheckoutSnapshot::state($snapshot, $record['amount']);
        $redirect = $checkout->paymentResult?->merchantAction?->redirectUrl;

        if (null !== $redirect && '' !== $redirect && !$this->validRedirect($redirect)) {
            throw new \RuntimeException('Invalid PAYONE redirect URL.');
        }

        $redirect ??= 'pending' === $state ? $record['redirect_url'] : null;
        $flow = $this->executionOnly($checkout) ? 'execution' : $record['payment_flow'];

        $this->transactions->update(
            $record['order_transaction_id'],
            [
                'snapshot'             => $snapshot,
                'payment_execution_id' => $snapshot['executionId'] ?? $record['payment_execution_id'],
                'payment_id'           => $snapshot['paymentId'] ?? $record['payment_id'],
                'state'                => $state,
                'redirect_url'         => $redirect,
                'payment_flow'         => $flow,
                'next_sync_at'         => $this->nextSync($record, $state),
                'sync_attempts'        => 0,
            ],
        );
        $this->states->apply($record, $snapshot, $context);
        $this->pickup->apply($record, $snapshot, $context);
        $this->operationReconciler->apply($record, $snapshot);
    }

    /**
     * @param TransactionRecord $record
     * @return TransactionRecord
     */
    private function recoverCheckout(array $record, PayoneGatewayFactoryInterface $gateway): array
    {
        $search = new GetCommerceCasesRequest(
            $record['merchant_id'],
            size: 2,
            merchantReference: $record['merchant_reference'],
        );
        $result = $this->audit->call(
            'commerce_case.recover',
            $search,
            static fn (GetCommerceCasesRequest $request) => $gateway->commerceCase()->search($request),
            $this->gateways->logContext($record),
        );

        if (1 !== count($result->items) || 1 !== count($result->items[0]->checkouts)) {
            throw new \RuntimeException('PAYONE creation is unresolved; no payment is retried automatically.');
        }

        $case     = $result->items[0];
        $checkout = $case->checkouts[0];
        $this->transactions->update(
            $record['order_transaction_id'],
            [
                'commerce_case_id' => $case->commerceCaseId,
                'checkout_id'      => $checkout->checkoutId,
            ],
        );

        return $this->transactions->require($record['order_transaction_id']);
    }

    /**
     * @param TransactionRecord $record
     * @param array<string, mixed> $snapshot
     */
    private function assertCheckoutMatchesTransaction(array $record, array $snapshot): void
    {
        if (isset($snapshot['amount']) && $snapshot['amount'] !== $record['amount']
            || isset($snapshot['currency']) && $snapshot['currency'] !== $record['currency']
            || isset($snapshot['checkoutId']) && $snapshot['checkoutId'] !== $record['checkout_id']) {
            throw new \RuntimeException('PAYONE checkout does not match the original transaction.');
        }
    }

    /**
     * Payment Execution is the only aftersales path once PAYONE has disabled Order Management, and also for a
     * captured SALE (e.g. SEPA direct debit): it collects the money while the items stay ORDERED, so Order
     * Management can neither capture, cancel nor return them.
     */
    private function executionOnly(CheckoutResultDto $checkout): bool
    {
        if (!in_array('PAYMENT_EXECUTION', $checkout->allowedPaymentActions, true)) {
            return false;
        }

        if (!in_array('ORDER_MANAGEMENT', $checkout->allowedPaymentActions, true)) {
            return true;
        }

        foreach ($checkout->paymentExecutions as $execution) {
            foreach ($execution->events as $event) {
                if ('SALE' === $event->type && 'CAPTURED' === $event->paymentStatus) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param TransactionRecord $record */
    private function nextSync(array $record, string $state): string|null
    {
        // The state sync leaves a failure to Shopware while the customer can still return. If the customer
        // never does, the failure has to be applied as soon as the window ends, not by the daily sync.
        $windowEnd = in_array($state, [ 'failed', 'cancelled' ], true)
            ? $this->transactions->returnWindowEnd($record['order_transaction_id'])
            : null;

        if (null !== $windowEnd) {
            return $windowEnd;
        }

        $utc     = new \DateTimeZone('UTC');
        $pending = in_array($state, [ 'pending', 'unknown' ], true)
            || $this->operations->hasPending($record['order_transaction_id']);
        // An authorization stays unresolved until it is captured or cancelled. Those go through the plugin's
        // own operations (polled every minute above) or webhooks, so an hourly check is enough otherwise.
        $interval = match (true) {
            $pending                => '+1 minute',
            'authorized' === $state => '+1 hour',
            default                 => '+1 day',
        };

        if ('+1 day' === $interval
            && new \DateTimeImmutable($record['created_at'], $utc) < new \DateTimeImmutable('-30 days', $utc)) {
            return null;
        }

        return (new \DateTimeImmutable($interval, $utc))->format('Y-m-d H:i:s.v');
    }

    private function validRedirect(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && 'https' === ($parts['scheme'] ?? '')
            && !in_array($parts['host'] ?? null, [ null, '', '0' ], true)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !preg_match('/[\x00-\x20\x7f]/', $url);
    }
}
