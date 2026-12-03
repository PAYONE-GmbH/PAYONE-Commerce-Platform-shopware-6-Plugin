<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

final class MinorUnits
{
    // PCP AmountOfMoney uses two decimals for every currency (API contract).
    public static function fromFloat(float $amount): int
    {
        if (!is_finite($amount) || abs($amount) > 9999999999.99) {
            throw new \InvalidArgumentException('Invalid payment amount.');
        }

        return (int) round(
            $amount * 100.0,
            0,
            PHP_ROUND_HALF_UP,
        );
    }
}
