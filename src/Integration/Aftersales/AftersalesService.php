<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Core\Payone\Exception\PayoneApiException;
use PayoneCommercePlatform\Shopware6\Core\Payone\Request\Checkout\GetCheckoutRequest;
use PayoneCommercePlatform\Shopware6\Integration\Logging\ApiAudit;
use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutBinding;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\OperationStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
final readonly class AftersalesService
{
    public function __construct(
        private TransactionStore $store,
        private OperationStore $operations,
        private PaymentOrchestrator $payments,
        private AftersalesOperationFactory $operationFactory,
        private ApiAudit $audit,
        private JsonSerializer $json,
    ) {
    }

    /**
     * @return TransactionRecord
     * @param array<array-key, mixed> $selection
     */
    public function execute(
        string $transactionId,
        string $action,
        string $operationId,
        array $selection,
        bool $final,
        string $reason,
        Context $context,
        int|null $refundAmount = null,
        bool $acceptExecutionFlow = false,
    ): array {
        if (!Uuid::isValid($operationId)
            || !in_array(
                $action,
                [
                'capture',
                'refund',
                'cancel',
                'pause',
            ],
                true,
            )) {
            throw new \InvalidArgumentException('Invalid aftersales operation.');
        }

        if (strlen($reason) > 255) {
            throw new \InvalidArgumentException('Reason is too long.');
        }
        $selection = ItemSelection::fromArray($selection);
        ksort($selection);
        $hash = hash(
            'sha256',
            $this->json->encode(
                [
                    $transactionId,
                    $action,
                    $selection,
                    $final,
                    $reason,
                    $refundAmount,
                ],
            ),
        );

        return $this->store->locked(
            $transactionId,
            /** @param TransactionRecord $record */
            function (array $record) use ($action, $operationId, $selection, $final, $reason, $hash, $context, $refundAmount, $acceptExecutionFlow): array {
                $operation = $this->operations->get($operationId);

                if (null !== $operation) {
                    if (!hash_equals($operation['request_hash'], $hash)) {
                        throw new \InvalidArgumentException('Operation identifier reused.', 409);
                    }

                    if ('completed' === $operation['state']) {
                        return $record;
                    }

                    throw new \RuntimeException(
                        'Operation outcome is unresolved. Reconcile it before creating another operation.',
                        409,
                    );
                }

                if ($this->operations->hasPending($record['order_transaction_id'])) {
                    throw new \RuntimeException('An earlier aftersales operation must be reconciled first.', 409);
                }
                $gateway    = $this->payments->gateway($record, $context);
                $caseId     = $record['commerce_case_id'] ?? throw new \InvalidArgumentException('Missing PAYONE commerce case.');
                $checkoutId = $record['checkout_id'] ?? throw new \InvalidArgumentException('Missing PAYONE checkout.');
                $query      = new GetCheckoutRequest(
                    $record['merchant_id'],
                    $caseId,
                    $checkoutId,
                );
                $checkout = $this->audit->call(
                    'checkout.get',
                    $query,
                    static fn (GetCheckoutRequest $request) => $gateway->checkout()->get($request),
                    $this->payments->logContext($record),
                );
                $checkout = CheckoutBinding::bind($checkout, $record['snapshot']);
                $this->payments->saveCheckout(
                    $record,
                    $checkout,
                    $context,
                );
                $record   = $this->store->require($record['order_transaction_id']);
                $prepared = $this->operationFactory->create(
                    $record,
                    $checkout,
                    $gateway,
                    $action,
                    $selection,
                    $final,
                    $reason,
                    $refundAmount,
                    $acceptExecutionFlow,
                    $this->operations->refundedQuantities($record['order_transaction_id']),
                );
                $this->operations->create(
                    $operationId,
                    $record['order_transaction_id'],
                    $action,
                    $hash,
                    $prepared->plan,
                    $record['snapshot'],
                );

                if ($prepared->switchToExecution) {
                    $this->store->update($record['order_transaction_id'], [ 'payment_flow' => 'execution' ]);
                }

                try {
                    $this->audit->call(
                        'aftersales.' . $action,
                        $prepared->request,
                        $prepared->call,
                        $this->payments->logContext($record) + [ 'operation_id' => $operationId ],
                    );
                    $this->operations->updateState($operationId, 'accepted');
                } catch (\Throwable $error) {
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
                    $this->operations->updateState($operationId, $definitive ? 'rejected' : 'unknown');

                    if ($definitive && 'pause' === $action) {
                        $this->store->update($record['order_transaction_id'], [ 'payment_flow' => $record['payment_flow'] ]);
                    }
                    $this->store->update($record['order_transaction_id'], [ 'next_sync_at' => TransactionStore::now() ]);

                    throw $error;
                }
                // A successful mutation is never replayed if the subsequent GET fails.
                $this->store->update($record['order_transaction_id'], [ 'next_sync_at' => TransactionStore::now() ]);
                $checkout = $this->audit->call(
                    'checkout.get',
                    $query,
                    static fn (GetCheckoutRequest $request) => $gateway->checkout()->get($request),
                    $this->payments->logContext($record),
                );
                $this->payments->saveCheckout(
                    $record,
                    $checkout,
                    $context,
                );

                return $this->store->require($record['order_transaction_id']);
            },
        );
    }
}
