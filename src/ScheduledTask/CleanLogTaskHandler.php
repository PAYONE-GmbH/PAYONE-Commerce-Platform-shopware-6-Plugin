<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\ScheduledTask;

use Doctrine\DBAL\Connection;
use PayoneCommercePlatform\Shopware6\Core\Content\Log\PayoneCommercePlatformLogCollection;
use PayoneCommercePlatform\Shopware6\Struct\PluginConfigStructInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: CleanLogTask::class)]
final class CleanLogTaskHandler extends ScheduledTaskHandler
{
    private const WEBHOOK_RETENTION_DAYS = 30;

    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     * @param EntityRepository<PayoneCommercePlatformLogCollection> $logRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        private readonly EntityRepository $logRepository,
        private readonly PluginConfigStructInterface $pluginConfig,
        LoggerInterface $exceptionLogger,
        private readonly Connection $connection,
    ) {
        parent::__construct($scheduledTaskRepository, $exceptionLogger);
    }

    #[\Override]
    public function run(): void
    {
        // Runs even when the plugin is switched off in its configuration: logging and webhooks carry on then.
        $this->cleanWebhooks();
        $days = $this->pluginConfig->getKeepLogsDays();

        if (null === $days) {
            $this->exceptionLogger->info('PayoneCommercePlatform: log cleanup is disabled ("Forever"), skipping');

            return;
        }
        $thresholdDate = new \DateTimeImmutable(sprintf('-%d days', $days));
        $context       = Context::createCLIContext();
        /** @var Criteria<string> $criteria */
        $criteria = new Criteria();
        $criteria->addFilter(
            new RangeFilter(
                'createdAt',
                [ 'lt' => $thresholdDate->format(Defaults::STORAGE_DATE_TIME_FORMAT) ],
            ),
        );
        $criteria->setLimit(1000);
        $criteria->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_NONE);
        $deadline = hrtime(true) + 15000000000;
        $deleted  = 0;

        try {
            do {
                $ids = $this->logRepository->searchIds($criteria, $context)->getIds();

                if (!$ids) {
                    break;
                }
                $this->logRepository->delete(
                    array_map(static fn (string $id): array => [ 'id' => $id ], $ids),
                    $context,
                );
                $deleted += count($ids);
            } while (1000 === count($ids) && hrtime(true) < $deadline);
        } catch (\Throwable $error) {
            $this->exceptionLogger->error(
                'PAYONE log cleanup failed.',
                [ 'exception_class' => $error::class, 'deleted' => $deleted ],
            );

            return;
        }
        $this->exceptionLogger->info('PAYONE log cleanup completed.', [ 'deleted' => $deleted, 'days' => $days ]);
    }

    /**
     * The webhook table only detects redelivered events. PAYONE stops redelivering after 24 hours, and an event
     * only triggers a GET anyway (see WebhookProcessor), so its row is not needed for long.
     */
    private function cleanWebhooks(): void
    {
        $threshold = (new \DateTimeImmutable(sprintf('-%d days', self::WEBHOOK_RETENTION_DAYS)))->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        try {
            do {
                $deleted = $this->connection->executeStatement(
                    'DELETE FROM payone_commerce_platform_webhook WHERE created_at < :threshold LIMIT 10000',
                    [ 'threshold' => $threshold ],
                );
            } while (10000 === $deleted);
        } catch (\Throwable $error) {
            $this->exceptionLogger->error('PAYONE webhook cleanup failed.', [ 'exception_class' => $error::class ]);
        }
    }
}
