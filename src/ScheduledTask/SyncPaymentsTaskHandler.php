<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\ScheduledTask;

use PayoneCommercePlatform\Shopware6\Integration\Aftersales\AftersalesQueue;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentOrchestrator;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionLockedException;
use PayoneCommercePlatform\Shopware6\Integration\Persistence\TransactionStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: SyncPaymentsTask::class)]
final class SyncPaymentsTaskHandler extends ScheduledTaskHandler
{
    /** About two days of hourly retries; a webhook or a manual status refresh schedules the sync again. */
    private const MAX_ATTEMPTS = 48;

    /** @param EntityRepository<ScheduledTaskCollection> $scheduledTasks */
    public function __construct(
        EntityRepository $scheduledTasks,
        private readonly LoggerInterface $logger,
        private readonly TransactionStore $store,
        private readonly PaymentOrchestrator $payments,
        private readonly AftersalesQueue $aftersales,
    ) {
        parent::__construct($scheduledTasks, $logger);
    }

    #[\Override]
    public function run(): void
    {
        $deadline = hrtime(true) + 45000000000;
        $this->aftersales->run($deadline);

        foreach ($this->store->due(10) as $record) {
            if (hrtime(true) >= $deadline) {
                break;
            }

            try {
                $this->payments->refresh($record['order_transaction_id'], Context::createCLIContext());
            } catch (TransactionLockedException) {
                // Someone else works on it right now, e.g. a webhook or the customer's return.
                continue;
            } catch (\Throwable $error) {
                $attempts = $record['sync_attempts'] + 1;
                $seconds  = min(3600, 30 * (1 << min(7, $attempts)));
                $giveUp   = $attempts >= self::MAX_ATTEMPTS;
                $this->store->deferSync(
                    $record['order_transaction_id'],
                    $record['next_sync_at'],
                    $attempts,
                    $giveUp ? null : (new \DateTimeImmutable('+' . $seconds . ' seconds', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
                );
                $this->logger->error(
                    $giveUp
                        ? 'PAYONE reconciliation stopped after repeated errors. Refresh the status in the order\'s PAYONE tab once the cause is fixed.'
                        : 'PAYONE reconciliation deferred.',
                    [
                        'type'            => 'status_sync',
                        'order_id'        => $record['order_id'],
                        'attempt'         => $attempts,
                        'exception_class' => $error::class,
                    ],
                );
            }
        }
    }
}
