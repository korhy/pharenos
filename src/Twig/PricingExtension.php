<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\PickupItem;
use App\Pricing\PriceCalculator;
use Twig\Attribute\AsTwigFunction;

/**
 * Exposes PriceCalculator to the templates (unit prices and totals in cents, to be formatted with `money`).
 */
final readonly class PricingExtension
{
    public function __construct(
        private PriceCalculator $priceCalculator,
    ) {
    }

    #[AsTwigFunction('item_unit_price')]
    public function unitPrice(PickupItem $item): int
    {
        return $this->priceCalculator->unitPrice($item);
    }

    /** A draft shows the current category price: the frozen one may date from an abandoned launch. */
    #[AsTwigFunction('item_current_unit_price')]
    public function currentUnitPrice(PickupItem $item): int
    {
        return $this->priceCalculator->currentUnitPrice($item);
    }

    /**
     * @param iterable<PickupItem> $items
     */
    #[AsTwigFunction('items_current_total')]
    public function currentItemsTotal(iterable $items): int
    {
        return $this->priceCalculator->currentItemsTotal($items);
    }

    /**
     * @param iterable<PickupItem> $items
     */
    #[AsTwigFunction('items_total')]
    public function itemsTotal(iterable $items): int
    {
        return $this->priceCalculator->itemsTotal($items);
    }
}
