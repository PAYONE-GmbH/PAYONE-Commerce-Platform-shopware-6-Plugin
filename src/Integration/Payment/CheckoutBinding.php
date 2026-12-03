<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Payment;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Checkout\CheckoutResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\Common\LineItemResultDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Enum\ProductType;

/**
 * @psalm-import-type Snapshot from CheckoutSnapshot
 * @psalm-import-type RequestedItem from CheckoutSnapshot
 */
final class CheckoutBinding
{
    /** Restore Shopware IDs: GET responses only contain PAYONE's item IDs. */
    /**
     * @param Snapshot $snapshot
     */
    public static function bind(CheckoutResultDto $checkout, array $snapshot): CheckoutResultDto
    {
        $known = [];

        foreach ($snapshot['items'] ?? [] as $item) {
            if (null !== $item['remoteId'] && '' !== $item['remoteId'] && '' !== $item['id']) {
                $known[$item['remoteId']] = $item;
            }
        }
        $requested     = $snapshot['requestedItems'] ?? [];
        $requestedById = [];

        foreach ($requested as $position) {
            $requestedById[$position['id']] = $position;
        }
        $expectedCount = [] !== $requested ? count($requested) : count($known);

        if (0 !== $expectedCount && count($checkout->lineItems) !== $expectedCount) {
            throw new \RuntimeException('PAYONE cart is incomplete or has changed since payment creation.');
        }
        $used      = [];
        $remoteIds = [];
        $items     = [];

        foreach ($checkout->lineItems as $index => $item) {
            $previous = $known[$item->payoneItemId ?? ''] ?? null;
            $local    = $previous['id'] ?? null;

            if (null !== $previous
                && ($previous['unitPrice'] !== $item->unitPrice || $previous['quantity'] !== $item->quantity)) {
                throw new \RuntimeException('PAYONE cart has changed since payment creation.');
            }

            if ((null === $local || '' === $local) && [] !== $requested) {
                $matches = [];

                foreach ($requested as $position) {
                    if (!isset($used[$position['id']]) && self::matches($item, $position)) {
                        $matches[] = $position;
                    }
                }
                $position = $requested[$index] ?? null;

                // An unchanged request order disambiguates identical cart entries. Reordered,
                // distinguishable entries are matched by their frozen price/product/quantity.
                if (null !== $position && !isset($used[$position['id']]) && self::matches($item, $position)) {
                    $local = $position['id'];
                } elseif (1 === count($matches)) {
                    $local = $matches[0]['id'];
                }
            }
            $local ??= [] === $requested ? $item->localId : null;

            if (null === $local || '' === $local || null === $item->payoneItemId || '' === $item->payoneItemId
                || isset($used[$local])
                || isset($remoteIds[$item->payoneItemId])) {
                throw new \RuntimeException('PAYONE line item could not be mapped safely.');
            }
            $used[$local]                   = true;
            $remoteIds[$item->payoneItemId] = true;
            $frozenType                     = $previous['type'] ?? $requestedById[$local]['type'] ?? null;

            if (null !== $item->type && null !== $frozenType && $item->type->value !== $frozenType) {
                throw new \RuntimeException('PAYONE product type has changed since payment creation.');
            }
            $type    = $item->type ?? ProductType::tryFrom($frozenType ?? '');
            $items[] = new LineItemResultDto(
                $local,
                $item->payoneItemId,
                $item->productNumber,
                $item->label,
                $item->unitPrice,
                $item->quantity,
                $item->taxAmount,
                $item->statuses,
                $type,
            );
        }

        return new CheckoutResultDto(
            $checkout->commerceCaseId,
            $checkout->checkoutId,
            $checkout->amount,
            $checkout->checkoutStatus,
            $checkout->paymentStatus,
            $checkout->amountSummary,
            $items,
            $checkout->paymentExecutions,
            $checkout->allowedPaymentActions,
            $checkout->paymentResult,
            $checkout->createdAt,
        );
    }

    /**
     * @param RequestedItem $position
     */
    private static function matches(LineItemResultDto $item, array $position): bool
    {
        return $item->unitPrice === $position['unitPrice'] && $item->quantity === $position['quantity']
            && ($item->productNumber ?? '') === ($position['productNumber'] ?? '')
            && ($item->label ?? '') === ($position['label'] ?? '')
            && (null === $item->type
            || in_array(
                $position['type'],
                [ '', '0' ],
                true,
            )
            || $item->type->value === $position['type']);
    }
}
