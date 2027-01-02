<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Security\Voter\PickupRequestVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class PickupRequestVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function draftAttributeProvider(): iterable
    {
        yield 'edit a draft' => [PickupRequestVoter::EDIT_DRAFT];
        yield 'pay' => [PickupRequestVoter::PAY];
    }

    #[DataProvider('draftAttributeProvider')]
    #[TestDox('U8: the owner of a draft may edit and pay it')]
    public function testTheOwnerOfADraftIsGranted(string $attribute): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($owner), self::request($owner, PickupStatus::Draft), $attribute));
    }

    #[DataProvider('draftAttributeProvider')]
    #[TestDox('U8: the owner of a published request may no longer edit or pay it')]
    public function testTheOwnerOfAPublishedRequestIsDenied(string $attribute): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($owner), self::request($owner, PickupStatus::Published), $attribute));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strangerProvider(): iterable
    {
        foreach (['edit' => PickupRequestVoter::EDIT_DRAFT, 'pay' => PickupRequestVoter::PAY, 'view' => PickupRequestVoter::VIEW] as $label => $attribute) {
            foreach (['user' => 'ROLE_USER', 'collector' => 'ROLE_COLLECTOR', 'admin' => 'ROLE_ADMIN'] as $kind => $role) {
                yield \sprintf('%s as %s', $label, $kind) => [$attribute, $role];
            }
        }
    }

    #[DataProvider('strangerProvider')]
    #[TestDox('U8/U9: another requester, a collector or an administrator is denied')]
    public function testAStrangerIsDenied(string $attribute, string $role): void
    {
        $stranger = self::user(2, [$role]);
        $request = self::request(self::user(1), PickupStatus::Draft);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($stranger), $request, $attribute));
    }

    #[DataProvider('draftAttributeProvider')]
    #[TestDox('U8: an anonymous token is denied')]
    public function testAnAnonymousTokenIsDenied(string $attribute): void
    {
        $request = self::request(self::user(1), PickupStatus::Draft);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(new NullToken(), $request, $attribute));
    }

    #[TestDox('U9: the owner may view their request, as a draft and once published')]
    public function testTheOwnerMayViewTheirRequest(): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($owner), self::request($owner, PickupStatus::Draft), PickupRequestVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($owner), self::request($owner, PickupStatus::Published), PickupRequestVoter::VIEW));
    }

    #[TestDox('U10: a verified user may create a request, an unverified one may not')]
    public function testCreateRequiresAVerifiedEmail(): void
    {
        $verified = self::user(1)->markAsVerified();
        $unverified = self::user(2);

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($verified), $verified, PickupRequestVoter::CREATE));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($unverified), $unverified, PickupRequestVoter::CREATE));
    }

    #[TestDox('U10: an attribute the voter does not handle makes it abstain')]
    public function testAnUnhandledAttributeAbstains(): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, self::vote(self::token($owner), self::request($owner, PickupStatus::Draft), 'ACCEPT'));
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function cancellableStatusProvider(): iterable
    {
        yield 'published' => [PickupStatus::Published];
        yield 'accepted' => [PickupStatus::Accepted];
    }

    #[DataProvider('cancellableStatusProvider')]
    #[TestDox('008 U2: the author may cancel a published or accepted request')]
    public function testTheOwnerMayCancel(PickupStatus $status): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote(self::token($owner), self::request($owner, $status), PickupRequestVoter::CANCEL));
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function notCancellableStatusProvider(): iterable
    {
        foreach ([PickupStatus::Draft, PickupStatus::Collected, PickupStatus::Deposited, PickupStatus::Closed, PickupStatus::Cancelled, PickupStatus::Expired] as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('notCancellableStatusProvider')]
    #[TestDox('008 U2: the author may not cancel in any other status')]
    public function testTheOwnerMayNotCancelInAnotherStatus(PickupStatus $status): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token($owner), self::request($owner, $status), PickupRequestVoter::CANCEL));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function cancelStrangerProvider(): iterable
    {
        yield 'another account' => ['ROLE_USER'];
        yield 'a collector' => ['ROLE_COLLECTOR'];
        yield 'an administrator' => ['ROLE_ADMIN'];
        yield 'a visitor' => [null];
    }

    #[DataProvider('cancelStrangerProvider')]
    #[TestDox('008 U2: nobody but the author may cancel a published request')]
    public function testOnlyTheAuthorMayCancel(?string $role): void
    {
        $token = null === $role ? new NullToken() : self::token(self::user(2, [$role]));
        $request = self::request(self::user(1), PickupStatus::Published);

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote($token, $request, PickupRequestVoter::CANCEL));
    }

    private static function vote(TokenInterface $token, mixed $subject, string $attribute): int
    {
        return (new PickupRequestVoter())->vote($token, $subject, [$attribute]);
    }

    private static function token(User $user): TokenInterface
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    /**
     * @param list<string> $roles
     */
    private static function user(int $id, array $roles = []): User
    {
        $user = (new User(new \DateTimeImmutable('2026-01-01')))
            ->setEmail(\sprintf('user%d@example.com', $id))
            ->setRoles($roles);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private static function request(User $requester, PickupStatus $status): PickupRequest
    {
        $request = new PickupRequest($requester, new \DateTimeImmutable('2027-01-04 10:00:00'));
        (new \ReflectionProperty(PickupRequest::class, 'status'))->setValue($request, $status);

        return $request;
    }
}
