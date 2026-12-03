<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Core\Content\Log;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<PayoneCommercePlatformLogEntity>
 */
final class PayoneCommercePlatformLogCollection extends EntityCollection
{
    #[\Override]
    protected function getExpectedClass(): string
    {
        return PayoneCommercePlatformLogEntity::class;
    }
}
