<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Aftersales;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\QuantityItemDto;

final readonly class AftersalesItemSelector
{
    /**
     * @param list<LineItemResultDto> $remoteItems
     * @param array<string, positive-int> $selection
     * @return list<QuantityItemDto>
     */
    public function select(array $remoteItems, string $action, array $selection): array
    {
        $items = [];
        $seen  = [];

        foreach ($remoteItems as $item) {
            if (null === $item->localId || '' === $item->localId
                || null === $item->payoneItemId || '' === $item->payoneItemId) {
                continue;
            }

            $available = $this->availableQuantity($item, $action);
            $quantity  = [] === $selection ? $available : $selection[$item->localId] ?? 0;

            if ($quantity > $available) {
                throw new \InvalidArgumentException('Selected quantity exceeds the eligible quantity.');
            }

            if ($quantity > 0) {
                $items[] = new QuantityItemDto($item->payoneItemId, $quantity);
                $seen[]  = $item->localId;
            }
        }

        if (array_diff(array_keys($selection), $seen)) {
            throw new \InvalidArgumentException('Unknown or ineligible line item.');
        }

        return $items;
    }

    private function availableQuantity(LineItemResultDto $item, string $action): int
    {
        $eligibleState = 'refund' === $action ? 'DELIVERED' : 'ORDERED';
        $available     = 0;

        foreach ($item->statuses as $status) {
            if ($eligibleState === $status['status']) {
                $available += $status['quantity'] ?? 0;
            }
        }

        return $available;
    }
}
