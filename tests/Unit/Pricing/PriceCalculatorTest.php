<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Entity\DeviceCategory;
use App\Entity\PickupItem;
use App\Pricing\PriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase
{
    #[TestDox('U1: the total is the sum of price x quantity, from the category price while not frozen')]
    public function testItemsTotalSumsPriceTimesQuantity(): void
    {
        $calculator = new PriceCalculator();
        $laptop = (new DeviceCategory())->setPriceCents(1250);
        $screen = (new DeviceCategory())->setPriceCents(3000);

        self::assertSame(5500, $calculator->itemsTotal([self::item($laptop, 2), self::item($screen, 1)]));
        self::assertSame(25000, $calculator->itemsTotal([self::item($laptop, 20)]));
    }

    #[TestDox('U1: a frozen unit price wins over the current category price')]
    public function testAFrozenPriceWinsOverTheCategoryPrice(): void
    {
        $category = (new DeviceCategory())->setPriceCents(1500);

        self::assertSame(2500, (new PriceCalculator())->itemsTotal([self::item($category, 2, 1250)]));
        self::assertSame(3000, (new PriceCalculator())->itemsTotal([self::item($category, 2, null)]));
    }

    #[DataProvider('splitProvider')]
    #[TestDox('U2: the fee is the floor of total x percent / 100, the collector gets the rest')]
    public function testSplit(int $total, int $fee, int $collector): void
    {
        $split = (new PriceCalculator())->split($total, 20);

        self::assertSame($fee, $split['fee']);
        self::assertSame($collector, $split['collector']);
        self::assertSame($total, $split['fee'] + $split['collector']);
        self::assertIsInt($split['fee']);
        self::assertIsInt($split['collector']);
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function splitProvider(): iterable
    {
        yield 'round amount' => [5500, 1100, 4400];
        yield 'rounded down' => [1999, 399, 1600];
        yield 'one cent' => [1, 0, 1];
        yield 'large amount' => [1_234_567, 246_913, 987_654];
    }

    private static function item(DeviceCategory $category, int $quantity, ?int $frozenPrice = null): PickupItem
    {
        return (new PickupItem())
            ->setDeviceCategory($category)
            ->setQuantity($quantity)
            ->setUnitPriceCents($frozenPrice);
    }
}
