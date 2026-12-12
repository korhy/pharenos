<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Admin accounts are created from the console, never by sign-up (CDC §6).
 */
final class CreateAdminCommandTest extends KernelTestCase
{
    public function testItCreatesAVerifiedAdministrator(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['un-mot-de-passe-admin']);

        $tester->execute(['email' => 'Admin@Example.com', 'first-name' => 'Alex', 'last-name' => 'Admin']);

        $tester->assertCommandIsSuccessful();
        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@example.com');
        self::assertNotNull($admin);
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertTrue($admin->isVerified());
    }

    public function testItRefusesAnEmailAlreadyUsed(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['un-mot-de-passe-admin']);
        $tester->execute(['email' => 'admin@example.com', 'first-name' => 'Alex', 'last-name' => 'Admin']);

        $tester = $this->commandTester();
        $tester->setInputs(['un-mot-de-passe-admin']);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'admin@example.com', 'first-name' => 'Bis', 'last-name' => 'Admin']));
    }

    private function commandTester(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:user:create-admin'));
    }
}
