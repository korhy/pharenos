<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\PickupRequestFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class PickupRequestFilterTest extends TestCase
{
    #[DataProvider('invalidRanges')]
    #[TestDox('U11: a "from" date after the "to" date is one violation on createdTo')]
    public function testFromAfterToIsRejected(string $from, string $to): void
    {
        $violations = $this->validate($from, $to);

        self::assertCount(1, $violations);
        self::assertSame('createdTo', $violations[0]['path']);
        self::assertSame('my_requests.filter.date_range_invalid', $violations[0]['message']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRanges(): iterable
    {
        yield 'from one day after to' => ['2027-01-06', '2027-01-05'];
    }

    #[DataProvider('validRanges')]
    #[TestDox('U11: equal dates, a single bound or no date are valid')]
    public function testValidRanges(?string $from, ?string $to): void
    {
        self::assertSame([], $this->validate($from, $to));
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function validRanges(): iterable
    {
        yield 'same day' => ['2027-01-05', '2027-01-05'];
        yield 'from only' => ['2027-01-05', null];
        yield 'to only' => [null, '2027-01-05'];
        yield 'none' => [null, null];
    }

    /**
     * @return list<array{path: string, message: string}>
     */
    private function validate(?string $from, ?string $to): array
    {
        $filter = new PickupRequestFilter();
        $filter->createdFrom = null === $from ? null : new \DateTimeImmutable($from, new \DateTimeZone('Europe/Paris'));
        $filter->createdTo = null === $to ? null : new \DateTimeImmutable($to, new \DateTimeZone('Europe/Paris'));

        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $result = [];
        foreach ($validator->validate($filter) as $violation) {
            $result[] = ['path' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $result;
    }
}
