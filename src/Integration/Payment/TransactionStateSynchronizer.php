<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;

/**
 * @psalm-import-type TransactionRecord from TransactionStore
 * @psalm-import-type Snapshot from CheckoutSnapshot
 */
final readonly class TransactionStateSynchronizer
{
    public function __construct(
        private Connection $connection,
        private StateMachineRegistry $states,
        private PaymentSettings $settings,
        private LoggerInterface $logger,
        private TransactionStore $transactions,
    ) {
    }

    /**
     * @param TransactionRecord $record
     * @param Snapshot $snapshot
     */
    public function apply(
        array $record,
        array $snapshot,
        Context $context,
    ): void {
        $desired = CheckoutSnapshot::state($snapshot, $record['amount']);

        // While the customer can still return, Shopware's pay()/finalize() transitions the transaction to
        // failed/cancelled itself when the handler throws. Doing it here first makes Shopware's transition illegal.
        if (in_array($desired, [ 'failed', 'cancelled' ], true)
            && $this->transactions->awaitsCustomerReturn($record['order_transaction_id'])) {
            $this->logger->info(
                'PAYONE transaction state left to Shopware while the customer return is pending.',
                [
                    'type'              => 'status_sync',
                    'order_id'          => $record['order_id'],
                    'payment_method_id' => $record['payment_method_id'],
                    'environment'       => $record['environment'],
                    'state'             => $desired,
                ],
            );

            return;
        }
        /** @var mixed $currentState */
        $currentState = $this->connection->fetchOne(
            'SELECT s.technical_name FROM order_transaction t INNER JOIN state_machine_state s ON s.id = t.state_id WHERE t.id = :id AND t.version_id = :version',
            [
                'id'      => Uuid::fromHexToBytes($record['order_transaction_id']),
                'version' => Uuid::fromHexToBytes($record['order_transaction_version_id']),
            ],
        );
        $current = false === $currentState ? '' : ArrayData::string([ 'state' => $currentState ], 'state');
        $target  = [
            'authorized'         => 'authorized',
            'paid'               => 'paid',
            'paid_partially'     => 'paid_partially',
            'refunded'           => 'refunded',
            'refunded_partially' => 'refunded_partially',
            'cancelled'          => 'cancelled',
            'failed'             => 'failed',
            'chargeback'         => 'chargeback',
            'pending'            => 'in_progress',
        ][$desired];

        if ($target === $current) {
            return;
        }

        // A stale/partial notification must never reopen a settled transaction. An authorization stays as it is
        // while PAYONE reports an intermediate status (e.g. a requested capture): the core only gets from
        // authorized to in_progress by way of paid.
        if ('pending' === $desired
            && in_array(
                $current,
                [
                'authorized',
                'paid',
                'paid_partially',
                'refunded',
                'refunded_partially',
                'chargeback',
                'cancelled',
                'failed',
            ],
                true,
            )) {
            return;
        }

        if ('authorized' === $desired
            && in_array(
                $current,
                [
                'paid',
                'refunded',
                'refunded_partially',
                'chargeback',
            ],
                true,
            )) {
            return;
        }

        // Failed and cancelled are both final states without money, so moving between them would only add a detour.
        if (in_array($desired, [ 'failed', 'cancelled' ], true) && in_array($current, [ 'failed', 'cancelled' ], true)) {
            return;
        }

        // PAYONE reports a refund as long as it exists, so "paid" over a refund can only come from outdated data.
        // Chargeback is left out on purpose: a won dispute legitimately returns to paid.
        if (in_array($desired, [ 'paid', 'paid_partially' ], true)
            && in_array($current, [ 'refunded', 'refunded_partially' ], true)) {
            return;
        }
        $profile = $this->settings->profile(
            $record['payment_method_id'],
            $record['sales_channel_id'],
            $context,
            false,
        );
        $action = match ($desired) {
            'paid'               => $profile->getStatusPaid(),
            'paid_partially'     => $profile->getStatusPartialCapture(),
            'refunded'           => $profile->getStatusRefund(),
            'refunded_partially' => $profile->getStatusPartialRefund(),
            'cancelled'          => $profile->getStatusCancelation(),
            'failed'             => $profile->getStatusFailed(),
            'authorized'         => 'authorize',
            'chargeback'         => 'chargeback',
            default              => 'process',
        };

        if (in_array(
            $action,
            [
                '',
                'none',
                'do_nothing',
            ],
            true,
        )) {
            return;
        }

        if (false !== $this->connection->fetchOne(
            "SELECT 1 FROM state_machine_transition tr JOIN state_machine_state t ON t.id = tr.to_state_id JOIN state_machine sm ON sm.id = tr.state_machine_id WHERE sm.technical_name = 'order_transaction.state' AND tr.action_name = :action AND t.technical_name = :state LIMIT 1",
            [ 'action' => $action, 'state' => $current ],
        )) {
            return;
        }

        try {
            // Walk only documented transitions. This also handles delayed refunds arriving before "paid".
            $path = $this->path(
                $current,
                $action,
                // Passing through "paid" fires paid flows (e.g. download release), so only money that was collected may use it.
                in_array($desired, [ 'refunded', 'refunded_partially', 'chargeback' ], true),
            );

            foreach ($path as $step) {
                $this->states->transition(
                    new Transition(
                        OrderTransactionDefinition::ENTITY_NAME,
                        $record['order_transaction_id'],
                        $step,
                        'stateId',
                    ),
                    $context,
                );
            }
            $this->logger->info(
                'PAYONE transaction state synchronized.',
                [
                    'type'              => 'status_sync',
                    'order_id'          => $record['order_id'],
                    'payment_method_id' => $record['payment_method_id'],
                    'environment'       => $record['environment'],
                    'from'              => $current,
                    'action'            => $action,
                ],
            );
        } catch (\Throwable $error) {
            $this->logger->error(
                'PAYONE transaction state transition failed.',
                [
                    'type'            => 'status_sync',
                    'order_id'        => $record['order_id'],
                    'exception_class' => $error::class,
                    'action'          => $action,
                ],
            );

            throw $error;
        }
    }

    /**
     * @return list<string>
     */
    private function path(
        string $current,
        string $action,
        bool $viaPaid,
    ): array {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT f.technical_name AS from_state, t.technical_name AS to_state, tr.action_name FROM state_machine_transition tr JOIN state_machine_state f ON f.id = tr.from_state_id JOIN state_machine_state t ON t.id = tr.to_state_id JOIN state_machine sm ON sm.id = tr.state_machine_id WHERE sm.technical_name = 'order_transaction.state' ORDER BY f.technical_name, tr.action_name, t.technical_name",
        );
        $detours = $viaPaid ? [ 'reopen', 'process', 'paid' ] : [ 'reopen', 'process' ];
        /** @var list<array{0: string, 1: list<string>}> $queue */
        $queue   = [ [ $current, [] ] ];
        $visited = [];

        while ($queue) {
            [ $state, $path ] = array_shift($queue);

            if (isset($visited[$state]) || count($path) > 4) {
                continue;
            }
            $visited[$state] = true;

            foreach ($rows as $row) {
                if (ArrayData::string($row, 'from_state') !== $state) {
                    continue;
                }
                $step = ArrayData::string($row, 'action_name');

                if ($step === $action) {
                    return [ ...$path, $action ];
                }

                if (in_array($step, $detours, true)) {
                    $queue[] = [ ArrayData::string($row, 'to_state'), [ ...$path, $step ] ];
                }
            }
        }

        throw new \RuntimeException('No valid payment state transition is available.');
    }
}
