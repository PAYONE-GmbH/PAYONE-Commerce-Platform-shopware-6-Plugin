<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Integration\Payment\CheckoutSnapshot;
use PHPUnit\Framework\TestCase;

class CheckoutSnapshotStateTest extends TestCase
{
    public function testAnEmptySnapshotOfAZeroAmountOrderIsNotCancelled(): void
    {
        // PaymentOrchestrator applies an empty snapshot after an unclear create error.
        self::assertSame('pending', CheckoutSnapshot::state([], 0));
    }

    public function testAFullyCancelledAmountIsStillCancelled(): void
    {
        self::assertSame('cancelled', CheckoutSnapshot::state([ 'amounts' => [ 'cancelled' => 1198 ] ], 1198));
        self::assertSame('cancelled', CheckoutSnapshot::state([ 'status' => 'CANCELLED' ], 0));
    }
}
