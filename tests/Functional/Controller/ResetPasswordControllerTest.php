<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\ResetPasswordRequest;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * « Mot de passe oublié » (CDC §7.I.E): same answer for known and unknown emails, single-use
 * link valid for 1 hour.
 */
final class ResetPasswordControllerTest extends WebTestCase
{
    use Factories;
    use FreshClientTrait;

    private const string NEW_PASSWORD = 'mon-nouveau-mot-de-passe';

    public function testTheAnswerIsTheSameForAKnownAndAnUnknownEmail(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        $this->requestReset($client, 'inconnu@example.com');
        self::assertResponseRedirects('/reset-password/check-email');
        self::assertQueuedEmailCount(0);
        $unknownPage = $client->followRedirect()->filter('main')->text();

        $this->requestReset($client, $user->getEmail());
        self::assertResponseRedirects('/reset-password/check-email');
        self::assertQueuedEmailCount(1);
        $knownPage = $client->followRedirect()->filter('main')->text();

        self::assertSame($unknownPage, $knownPage);
    }

    public function testASuspendedAccountReceivesNoResetEmail(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->suspended()->create();

        $this->requestReset($client, $user->getEmail());

        self::assertResponseRedirects('/reset-password/check-email');
        self::assertQueuedEmailCount(0);
    }

    public function testTheLinkChangesThePasswordAndWorksOnlyOnce(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        $this->requestReset($client, $user->getEmail());
        $resetUrl = $this->resetUrlFromEmail();

        $this->chooseNewPassword($client, $resetUrl);
        self::assertResponseRedirects('/login');

        // The new password works.
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Se connecter')->form(['_username' => $user->getEmail(), '_password' => self::NEW_PASSWORD]));
        self::assertResponseRedirects('/');

        // Same link again: refused.
        $client->request('GET', $resetUrl);
        $client->followRedirect();
        self::assertResponseRedirects('/reset-password');
    }

    public function testAnExpiredLinkIsRefused(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();
        $token = static::getContainer()->get(ResetPasswordHelperInterface::class)->generateResetToken($user)->getToken();

        static::getContainer()->get(EntityManagerInterface::class)->createQueryBuilder()
            ->update(ResetPasswordRequest::class, 'r')
            ->set('r.expiresAt', ':past')
            ->setParameter('past', new \DateTimeImmutable('-1 minute'))
            ->getQuery()
            ->execute();

        $client->request('GET', '/reset-password/reset/'.$token);
        $client->followRedirect();

        self::assertResponseRedirects('/reset-password');
        $client->followRedirect();
        self::assertSelectorExists('[role="alert"]');
    }

    public function testTheResetPageWithoutATokenIsNotFound(): void
    {
        $client = self::createClientWithFreshIp();
        $client->request('GET', '/reset-password/reset');

        self::assertResponseStatusCodeSame(404);
    }

    private function requestReset(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/reset-password');
        $client->submit($crawler->selectButton('Envoyer le lien')->form(['reset_password_request_form[email]' => $email]));
    }

    private function resetUrlFromEmail(): string
    {
        $email = self::getMailerMessage();
        if (!$email instanceof Email) {
            self::fail('No reset email was sent.');
        }
        if (1 !== preg_match('#https?://\S+/reset-password/reset/\S+#', (string) $email->getTextBody(), $matches)) {
            self::fail('The reset email contains no reset link.');
        }

        return $matches[0];
    }

    private function chooseNewPassword(KernelBrowser $client, string $resetUrl): void
    {
        $client->request('GET', $resetUrl);
        self::assertResponseRedirects('/reset-password/reset');
        $crawler = $client->followRedirect();

        $client->submit($crawler->selectButton('Enregistrer le mot de passe')->form([
            'change_password_form[plainPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[plainPassword][second]' => self::NEW_PASSWORD,
        ]));
    }
}
