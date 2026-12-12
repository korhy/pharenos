<?php

declare(strict_types=1);

namespace App\Tests\Functional\Entity;

use App\Factory\DeviceCategoryFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class DeviceCategoryValidationTest extends KernelTestCase
{
    use Factories;

    #[DataProvider('priceProvider')]
    #[TestDox('F19: the price in cents is between 1 and 1 000 000')]
    public function testThePriceBounds(int $priceCents, bool $valid): void
    {
        self::assertSame($valid, 0 === $this->violationsOn(['priceCents' => $priceCents], 'priceCents'));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function priceProvider(): iterable
    {
        yield 'minus one' => [-1, false];
        yield 'zero' => [0, false];
        yield 'one' => [1, true];
        yield 'cap' => [1_000_000, true];
        yield 'above the cap' => [1_000_001, false];
    }

    #[DataProvider('nameProvider')]
    #[TestDox('F20: the name is required and 100 characters at most')]
    public function testTheNameLength(string $name, bool $valid): void
    {
        self::assertSame($valid, 0 === $this->violationsOn(['name' => $name], 'name'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function nameProvider(): iterable
    {
        yield 'empty' => ['', false];
        yield '101 characters' => [str_repeat('a', 101), false];
        yield '100 characters' => [str_repeat('a', 100), true];
    }

    #[TestDox('F20: the description may be null')]
    public function testTheDescriptionMayBeNull(): void
    {
        self::assertSame(0, $this->violationsOn(['description' => null], 'description'));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function violationsOn(array $attributes, string $property): int
    {
        self::bootKernel();
        $category = DeviceCategoryFactory::new()->withoutPersisting()->create($attributes);
        /** @var ValidatorInterface $validator */
        $validator = static::getContainer()->get(ValidatorInterface::class);

        return \count($validator->validateProperty($category, $property));
    }
}
