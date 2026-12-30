<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\User;
use App\Security\Voter\CollectorProfileVoter;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class CollectorProfileVoterTest extends TestCase
{
    #[TestDox('U6: a verified user may apply for themselves')]
    public function testAVerifiedUserMayApply(): void
    {
        $user = self::user(1)->markAsVerified();

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($user), $user));
    }

    #[TestDox('U6: an unverified user may not apply')]
    public function testAnUnverifiedUserMayNotApply(): void
    {
        $user = self::user(1);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($user), $user));
    }

    #[TestDox('U6: nobody may apply for another account')]
    public function testAUserMayNotApplyForAnotherAccount(): void
    {
        $user = self::user(1)->markAsVerified();
        $other = self::user(2)->markAsVerified();

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($user), $other));
    }

    #[TestDox('U6: an anonymous visitor may not apply')]
    public function testAnAnonymousVisitorMayNotApply(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(new NullToken(), self::user(1)->markAsVerified()));
    }

    private static function vote(TokenInterface $token, User $subject): int
    {
        return (new CollectorProfileVoter())->vote($token, $subject, [CollectorProfileVoter::APPLY]);
    }

    private static function token(User $user): TokenInterface
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private static function user(int $id): User
    {
        $user = (new User(new \DateTimeImmutable('2026-01-01')))->setEmail(\sprintf('user%d@example.com', $id));
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }
}
