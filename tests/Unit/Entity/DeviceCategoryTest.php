<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DeviceCategory;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class DeviceCategoryTest extends TestCase
{
    #[TestDox('U12: the name is stored without leading and trailing spaces')]
    public function testTheNameIsTrimmed(): void
    {
        $category = (new DeviceCategory())->setName('  Ordinateur portable  ');

        self::assertSame('Ordinateur portable', $category->getName());
    }
}
