<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class UpdateCheckTask extends ScheduledTask
{
    #[\Override]
    public static function getTaskName(): string
    {
        return 'payone_commerce_platform.update_check';
    }

    #[\Override]
    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
