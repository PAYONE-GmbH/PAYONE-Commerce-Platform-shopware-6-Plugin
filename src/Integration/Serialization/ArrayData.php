<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Serialization;

final class ArrayData
{
    /** @param array<array-key, mixed> $data */
    public static function string(array $data, string $key): string
    {
        /** @var mixed $value */
        $value = $data[$key] ?? null;

        if (!is_string($value)) {
            throw new \InvalidArgumentException('Expected a string for ' . $key . '.');
        }

        return $value;
    }

    /** @param array<array-key, mixed> $data */
    public static function nullableString(array $data, string $key): string|null
    {
        if (!isset($data[$key])) {
            return null;
        }

        return self::string($data, $key);
    }

    /** @param array<array-key, mixed> $data */
    public static function integer(array $data, string $key): int
    {
        /** @var mixed $value */
        $value = $data[$key] ?? null;

        if (!is_int($value)) {
            throw new \InvalidArgumentException('Expected an integer for ' . $key . '.');
        }

        return $value;
    }

    /** @param array<array-key, mixed> $data */
    public static function nullableInteger(array $data, string $key): int|null
    {
        if (!isset($data[$key])) {
            return null;
        }

        return self::integer($data, $key);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public static function array(array $data, string $key): array
    {
        /** @var mixed $value */
        $value = $data[$key] ?? [];

        if (!is_array($value)) {
            throw new \InvalidArgumentException('Expected an array for ' . $key . '.');
        }

        return $value;
    }

    /** @param array<array-key, mixed> $data */
    public static function databaseInteger(array $data, string $key): int
    {
        /** @var mixed $value */
        $value = $data[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value && $value >= PHP_INT_MIN
            && $value < PHP_INT_MAX) {
            return (int) $value;
        }
        // DBAL drivers can return numeric SQL columns as strings. JSON input cannot use this conversion.
        $text = self::string($data, $key);

        if (preg_match(
            '/^(-?\d+)\.0+\z/',
            $text,
            $matches,
        )) {
            $text = $matches[1];
        }
        $value = filter_var($text, FILTER_VALIDATE_INT);

        if (false === $value) {
            throw new \UnexpectedValueException('Invalid integer column ' . $key . '.');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $result = [];

        /** @var mixed $value */
        foreach (self::array($data, $key) as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Expected strings for ' . $key . '.');
            }
            $result[] = $value;
        }

        return $result;
    }
}
