<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Entity\PickupItem;

/**
 * Prices in integer cents (CDC §9 « Paiement »). Pure: no I/O, no clock.
 */
final class PriceCalculator
{
    /**
     * Sum of unit price x quantity. The frozen unit price wins over the current category price.
     *
     * @param iterable<PickupItem> $items
     */
    public function itemsTotal(iterable $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $this->unitPrice($item) * $item->getQuantity();
        }

        return $total;
    }

    /**
     * Same sum with the categories' current prices: what a draft will be charged at its next checkout.
     *
     * @param iterable<PickupItem> $items
     */
    public function currentItemsTotal(iterable $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $this->currentUnitPrice($item) * $item->getQuantity();
        }

        return $total;
    }

    public function currentUnitPrice(PickupItem $item): int
    {
        return $item->getDeviceCategory()->getPriceCents() ?? 0;
    }

    public function unitPrice(PickupItem $item): int
    {
        return $item->getUnitPriceCents() ?? $item->getDeviceCategory()->getPriceCents() ?? 0;
    }

    /**
     * The platform fee is the percentage of the total rounded down to the cent; the collector gets the rest.
     *
     * @return array{fee: int, collector: int}
     */
    public function split(int $totalCents, int $feePercent): array
    {
        $fee = intdiv($totalCents * $feePercent, 100);

        return ['fee' => $fee, 'collector' => $totalCents - $fee];
    }
}
