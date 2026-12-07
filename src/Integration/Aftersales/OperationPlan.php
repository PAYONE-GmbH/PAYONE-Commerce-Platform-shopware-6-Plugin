<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Integration\Serialization\ArrayData;

/** @psalm-type Plan = array{items?: array<string, positive-int>, refundAmount?: positive-int} */
final class OperationPlan
{
    /**
     * @param array<array-key, mixed> $data
     * @return Plan
     */
    public static function fromArray(array $data): array
    {
        $result = [];

        if (isset($data['items'])) {
            $result['items'] = ItemSelection::fromArray(ArrayData::array($data, 'items'));
        }

        if (isset($data['refundAmount'])) {
            $amount = ArrayData::integer($data, 'refundAmount');

            if ($amount <= 0) {
                throw new \InvalidArgumentException('Invalid operation refund amount.');
            }
            $result['refundAmount'] = $amount;
        }

        return $result;
    }
}
