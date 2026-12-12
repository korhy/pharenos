<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Enum\UserStatus;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class UserCheckerTest extends TestCase
{
    public function testAnActiveAccountPasses(): void
    {
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPostAuth($this->user(UserStatus::Active));
    }

    public function testASuspendedAccountIsRefusedWithAnExplicitMessage(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('security.login.account_suspended');

        (new UserChecker())->checkPostAuth($this->user(UserStatus::Suspended));
    }

    public function testAnAnonymizedAccountLooksLikeBadCredentials(): void
    {
        $this->expectException(BadCredentialsException::class);

        (new UserChecker())->checkPostAuth($this->user(UserStatus::Anonymized));
    }

    public function testTheStatusIsNotCheckedBeforeThePassword(): void
    {
        $this->expectNotToPerformAssertions();

        (new UserChecker())->checkPreAuth($this->user(UserStatus::Suspended));
    }

    private function user(UserStatus $status): User
    {
        return (new User(new \DateTimeImmutable()))->setEmail('user@example.com')->setStatus($status);
    }
}
