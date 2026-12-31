<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class UserRolesTest extends TestCase
{
    #[TestDox('U2: granting then revoking ROLE_COLLECTOR leaves ROLE_ADMIN')]
    public function testRevokingTheCollectorRoleKeepsTheOtherRoles(): void
    {
        $user = (new User(new \DateTimeImmutable('2026-12-01')))->setRoles(['ROLE_ADMIN']);

        $user->grantRole('ROLE_COLLECTOR');
        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_COLLECTOR', 'ROLE_USER'], $user->getRoles());
        $user->revokeRole('ROLE_COLLECTOR');

        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    #[TestDox('U2: granting a role twice does not duplicate it')]
    public function testGrantingTwiceDoesNotDuplicate(): void
    {
        $user = new User(new \DateTimeImmutable('2026-12-01'));

        $user->grantRole('ROLE_COLLECTOR');
        $user->grantRole('ROLE_COLLECTOR');

        $stored = (new \ReflectionProperty(User::class, 'roles'))->getValue($user);
        self::assertSame(['ROLE_COLLECTOR'], $stored);
    }
}
