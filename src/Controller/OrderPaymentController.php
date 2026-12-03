<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Controller;

use PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesService;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\AftersalesQueueStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\OperationStore;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 */
#[Route(defaults: [ '_routeScope' => [ 'api' ] ])]
final class OrderPaymentController extends AbstractController
{
    public function __construct(
        private readonly TransactionStore $store,
        private readonly PaymentOrchestrator $payments,
        private readonly AftersalesService $aftersales,
        private readonly OperationStore $operations,
        private readonly AftersalesQueueStore $queue,
        private readonly PaymentProfileResolver $profiles,
        private readonly JsonSerializer $json,
        private readonly PcpPaymentMethodRegistry $methods,
    ) {
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/order/{orderId}',
        name: 'api.action.pcp.order',
        methods: [ 'GET' ],
        defaults: [ '_acl' => [ 'order:read' ] ],
    )]
    public function detail(string $orderId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($orderId)) {
            return $this->json([ 'error' => 'Invalid order.' ], 400);
        }
        $transactions = [];

        foreach ($this->store->forOrder($orderId) as $record) {
            $data              = $this->publicRecord($record);
            $data['profileId'] = $this->profiles->resolveProfile(
                $record['payment_method_id'],
                $record['sales_channel_id'],
                $context,
            )?->getId();
            $data['operations']          = $this->operations->forTransaction($record['order_transaction_id']);
            $data['refundedQuantities']  = (object) $this->operations->refundedQuantities($record['order_transaction_id']);
            $data['automaticOperations'] = $this->queue->forTransaction($record['order_transaction_id']);
            $transactions[]              = $data;
        }

        return $this->json(
            [ 'transactions' => $transactions ],
            200,
            [ 'Cache-Control' => 'no-store' ],
        );
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/transaction/{transactionId}/refresh',
        name: 'api.action.pcp.refresh',
        methods: [ 'POST' ],
        // Reconciliation transitions the transaction, so reading the order is not enough. order:update is what
        // the order editor role grants; no standard role contains order_transaction:update.
        defaults: [ '_acl' => [ 'order:update' ] ],
    )]
    public function refresh(string $transactionId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($transactionId) || null === $this->store->get($transactionId)) {
            return $this->json([ 'error' => 'Unknown transaction.' ], 404);
        }

        try {
            return $this->json($this->publicRecord($this->payments->refresh($transactionId, $context)));
        } catch (\Throwable $error) {
            return $this->json(
                [ 'error' => 'The payment status could not be reconciled.' ],
                409 === $error->getCode() ? 409 : 503,
            );
        }
    }

    #[Route(
        path: '/api/_action/payone-commerce-platform/transaction/{transactionId}/{action}',
        name: 'api.action.pcp.aftersales',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'order:update', 'order_transaction:update' ] ],
    )]
    public function action(
        string $transactionId,
        string $action,
        Request $request,
        Context $context,
    ): JsonResponse {
        if (!Uuid::isValid($transactionId) || null === $this->store->get($transactionId)) {
            return $this->json([ 'error' => 'Unknown transaction.' ], 404);
        }

        if (strlen($request->getContent()) > 65536) {
            return $this->json([ 'error' => 'Invalid request.' ], 413);
        }

        try {
            $data = $this->json->decodeArray($request->getContent(), 16);
            /** @var mixed $operationId */
            $operationId = $data['operationId'] ?? null;
            /** @var mixed $items */
            $items = $data['items'] ?? [];
            /** @var mixed $final */
            $final = $data['final'] ?? false;
            /** @var mixed $reason */
            $reason = $data['reason'] ?? '';

            if (!is_string($operationId) || !is_array($items) || !is_bool($final) || !is_string($reason)
                || isset($data['refundAmount']) && !is_int($data['refundAmount'])) {
                throw new \InvalidArgumentException();
            }
            $record = $this->aftersales->execute(
                $transactionId,
                $action,
                $operationId,
                $items,
                $final,
                $reason,
                $context,
                $data['refundAmount'] ?? null,
                true === ($data['acceptExecutionFlow'] ?? false),
            );

            return $this->json($this->publicRecord($record));
        } catch (\InvalidArgumentException|NotEncodableValueException|NotNormalizableValueException) {
            return $this->json([ 'error' => 'Invalid or ineligible aftersales operation.' ], 400);
        } catch (\Throwable $error) {
            // Only the operation of this transaction, the ID comes from the request.
            $operation = isset($operationId) && is_string($operationId) ? $this->operations->get($operationId) : null;

            if (null !== $operation && $transactionId === $operation['order_transaction_id']
                && 'rejected' === $operation['state']) {
                return $this->json([ 'error' => 'PAYONE rejected the operation.' ], 422);
            }

            return $this->json(
                [
                    'error' => 'The operation is unresolved. Refresh its status before attempting another operation.',
                ],
                409 === $error->getCode() ? 409 : 503,
            );
        }
    }

    /**
     * @param TransactionRecord $record
     * @return array<string, mixed>
     */
    private function publicRecord(array $record): array
    {
        return [
            'transactionId'   => $record['order_transaction_id'],
            'method'          => $record['technical_name'],
            'pausable'        => true === $this->methods->getByTechnicalName($record['technical_name'])?->isPausable(),
            'paymentMethodId' => $record['payment_method_id'],
            'environment'     => $record['environment'],
            'state'           => $record['state'],
            'flow'            => $record['payment_flow'],
            'amount'          => $record['amount'],
            'currency'        => $record['currency'],
            'commerceCaseId'  => $record['commerce_case_id'],
            'checkoutId'      => $record['checkout_id'],
            'snapshot'        => $record['snapshot'],
            'lastWebhookAt'   => $record['last_webhook_at'],
        ];
    }
}
