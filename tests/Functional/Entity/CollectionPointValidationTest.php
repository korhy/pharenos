<?php

declare(strict_types=1);

namespace App\Tests\Functional\Entity;

use App\Factory\CollectionPointFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class CollectionPointValidationTest extends KernelTestCase
{
    use Factories;

    #[DataProvider('postalCodeProvider')]
    #[TestDox('F22: the postal code is exactly 5 digits')]
    public function testThePostalCode(string $postalCode, bool $valid): void
    {
        self::assertSame($valid, 0 === $this->violationsOn(['postalCode' => $postalCode], 'postalCode'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function postalCodeProvider(): iterable
    {
        yield '4 digits' => ['7500', false];
        yield '6 digits' => ['750001', false];
        yield 'with a space' => ['75 00', false];
        yield 'letters' => ['ABCDE', false];
        yield 'valid' => ['75001', true];
        yield 'leading zero' => ['01000', true];
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, bool}>
     */
    public static function fieldProvider(): iterable
    {
        yield 'empty name' => [['name' => ''], 'name', false];
        yield 'name of 151 characters' => [['name' => str_repeat('a', 151)], 'name', false];
        yield 'name of 150 characters' => [['name' => str_repeat('a', 150)], 'name', true];
        yield 'empty street' => [['street' => ''], 'street', false];
        yield 'empty city' => [['city' => ''], 'city', false];
        yield 'hours of 256 characters' => [['openingHours' => str_repeat('a', 256)], 'openingHours', false];
        yield 'hours of 255 characters' => [['openingHours' => str_repeat('a', 255)], 'openingHours', true];
        yield 'null hours' => [['openingHours' => null], 'openingHours', true];
        yield 'no accepted category' => [['acceptedCategories' => []], 'acceptedCategories', false];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('fieldProvider')]
    #[TestDox('F23: name, street, city, hours and accepted categories constraints')]
    public function testTheOtherFields(array $attributes, string $property, bool $valid): void
    {
        self::assertSame($valid, 0 === $this->violationsOn($attributes, $property));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function violationsOn(array $attributes, string $property): int
    {
        self::bootKernel();
        $point = CollectionPointFactory::new()->withoutPersisting()->create($attributes);
        /** @var ValidatorInterface $validator */
        $validator = static::getContainer()->get(ValidatorInterface::class);

        return \count($validator->validateProperty($point, $property));
    }
}
