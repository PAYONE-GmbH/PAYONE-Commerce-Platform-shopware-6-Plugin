<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\ScheduledTask;

use PayoneCommercePlatform\Shopware6\UpdateCheck\UpdateChecker;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: UpdateCheckTask::class)]
final class UpdateCheckTaskHandler extends ScheduledTaskHandler
{
    /** @param EntityRepository<ScheduledTaskCollection> $scheduledTasks */
    public function __construct(
        EntityRepository $scheduledTasks,
        LoggerInterface $logger,
        private readonly UpdateChecker $updateChecker,
    ) {
        parent::__construct($scheduledTasks, $logger);
    }

    #[\Override]
    public function run(): void
    {
        // Does nothing when the check is switched off; failures are logged by the checker and never fail the task.
        $this->updateChecker->check();
    }
}
