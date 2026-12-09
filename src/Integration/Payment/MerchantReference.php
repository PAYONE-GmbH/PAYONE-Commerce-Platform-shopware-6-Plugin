<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

/**
 * Merchant references sent to PAYONE.
 *
 * Default: sw-<transaction id>, with -2, -3 … for retries. Optionally the Shopware order number with a configurable
 * prefix, e.g. SHOP1-10001, again with -2, -3 … for retries and further transactions of the same order.
 *
 * Limits (PCP API): commerce case / checkout reference 40 characters, payment (order) reference 20 characters,
 * SEPA mandate reference 35 characters. A reference from the order number is only used when it consists of
 * letters, digits and "-" and leaves room for an attempt suffix; otherwise the default is used.
 */
final class MerchantReference
{
    public const MAX_ORDER_NUMBER_REFERENCE = 32;
    public const MAX_MANDATE                = 35;
    public const MAX_PAYMENT_REFERENCE      = 20;

    private const LEGACY_PATTERN = '/^sw-[a-f0-9]{32}(-\d+)?\z/';
    private const ALLOWED        = '/^[A-Za-z0-9][A-Za-z0-9-]*\z/';

    private function __construct()
    {
    }

    /**
     * Reference of the first attempt. $prefix null means the order number is not used.
     */
    public static function base(string $transactionId, string|null $prefix, string|null $orderNumber): string
    {
        if (null !== $prefix && null !== $orderNumber && '' !== trim($orderNumber)) {
            $candidate = trim($prefix) . trim($orderNumber);

            if (strlen($candidate) <= self::MAX_ORDER_NUMBER_REFERENCE && preg_match(self::ALLOWED, $candidate)) {
                return $candidate;
            }
        }

        return 'sw-' . $transactionId;
    }

    /** Candidate for attempt $attempt (1 = first attempt) of $base. */
    public static function attempt(string $base, int $attempt): string
    {
        return $attempt <= 1 ? $base : $base . '-' . $attempt;
    }

    /**
     * Attempt number of $reference relative to $base, or 0 if $reference was not built from $base
     * (e.g. the prefix was changed meanwhile).
     */
    public static function attemptOf(string $reference, string $base): int
    {
        if ($reference === $base) {
            return 1;
        }

        if (!str_starts_with($reference, $base . '-')) {
            return 0;
        }
        $suffix = substr($reference, strlen($base) + 1);

        return ctype_digit($suffix) ? (int) $suffix : 0;
    }

    public static function isLegacy(string $reference): bool
    {
        return 1 === preg_match(self::LEGACY_PATTERN, $reference);
    }

    /** SEPA mandate reference: <transaction id>[-<attempt>] for the default format, the reference itself otherwise. */
    public static function mandate(string $reference): string
    {
        return self::isLegacy($reference) ? substr($reference, 3) : $reference;
    }

    /** Payment (order) reference, limited to 20 characters. */
    public static function payment(string $reference, string $transactionId): string
    {
        return self::isLegacy($reference) || strlen($reference) > self::MAX_PAYMENT_REFERENCE
            ? substr($transactionId, 0, self::MAX_PAYMENT_REFERENCE)
            : $reference;
    }
}
