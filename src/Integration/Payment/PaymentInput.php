<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

final class PaymentInput
{
    /**
     * Keeps the CSRF token and the fields the payment handler declares, everything else is dropped.
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $fields
     * @return array<string, string>
     */
    public static function fromArray(array $data, array $fields): array
    {
        $result = [];

        foreach ([ 'csrf', ...$fields ] as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            if (!is_string($data[$key]) || strlen($data[$key]) > 32768) {
                throw new PaymentInputException('Invalid payment input.');
            }
            $result[$key] = $data[$key];
        }

        return $result;
    }
}
