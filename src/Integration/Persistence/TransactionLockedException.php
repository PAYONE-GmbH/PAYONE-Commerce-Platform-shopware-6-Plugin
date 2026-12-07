<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Persistence;

/**
 * Another process works on the transaction right now. Callers may simply retry later; the code stays 409, which
 * the controllers already answer as a conflict.
 */
final class TransactionLockedException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('PAYONE transaction is being processed.', 409);
    }
}
