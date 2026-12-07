<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

final class ItemSelection
{
    /**
     * @param array<array-key, mixed> $data
     * @return array<string, positive-int>
     */
    public static function fromArray(array $data): array
    {
        $result = [];

        /** @var mixed $quantity */
        foreach ($data as $id => $quantity) {
            if (!is_string($id) || !is_int($quantity) || $quantity <= 0) {
                throw new \InvalidArgumentException('Invalid item quantity.');
            }
            $result[$id] = $quantity;
        }

        return $result;
    }
}
