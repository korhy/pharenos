<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Functional\FreshClientTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * Login, remember me, throttling and logout (CDC §7.I.D).
 */
final class SecurityControllerTest extends WebTestCase
{
    use Factories;
    use FreshClientTrait;

    public function testValidCredentialsLogInAndStampTheLastLogin(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD);

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('header', 'Se déconnecter');
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->find($user->getId())?->getLastLoginAt());
    }

    public function testTheErrorIsIdenticalForAnUnknownEmailAndAWrongPassword(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        $this->submitLogin($client, 'inconnu@example.com', UserFactory::DEFAULT_PASSWORD);
        $unknownEmailError = $client->followRedirect()->filter('[role="alert"]')->text();

        $this->submitLogin($client, $user->getEmail(), 'mauvais-mot-de-passe');
        $wrongPasswordError = $client->followRedirect()->filter('[role="alert"]')->text();

        self::assertNotSame('', $unknownEmailError);
        self::assertSame($unknownEmailError, $wrongPasswordError);
    }

    public function testLoginIsBlockedAfterFiveFailures(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->submitLogin($client, $user->getEmail(), 'mauvais-mot-de-passe');
        }

        // Even the right password is refused while the limit applies.
        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives');
        self::assertNull(static::getContainer()->get(UserRepository::class)->find($user->getId())?->getLastLoginAt());
    }

    public function testASuspendedAccountCannotLogIn(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->suspended()->create();

        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Votre compte est suspendu');
    }

    public function testASuspendedAccountWithAWrongPasswordGetsTheGenericError(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->suspended()->create();

        $this->submitLogin($client, $user->getEmail(), 'mauvais-mot-de-passe');

        $client->followRedirect();
        self::assertSelectorTextNotContains('[role="alert"]', 'suspendu');
    }

    public function testAnAnonymizedAccountGetsTheGenericError(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->anonymized()->create();

        $this->submitLogin($client, 'inconnu@example.com', UserFactory::DEFAULT_PASSWORD);
        $genericError = $client->followRedirect()->filter('[role="alert"]')->text();

        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD);

        self::assertSame($genericError, $client->followRedirect()->filter('[role="alert"]')->text());
    }

    public function testRememberMeSetsTheCookieOnlyWhenAsked(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::createOne();

        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD);
        self::assertBrowserNotHasCookie('REMEMBERME');

        $client->request('GET', '/');
        $client->submit($client->getCrawler()->selectButton('Se déconnecter')->form());

        $this->submitLogin($client, $user->getEmail(), UserFactory::DEFAULT_PASSWORD, rememberMe: true);
        self::assertBrowserHasCookie('REMEMBERME');
    }

    public function testLogoutIsAPostWithACsrfToken(): void
    {
        $client = self::createClientWithFreshIp();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/logout');
        $client->request('GET', '/login');
        self::assertResponseRedirects('/', message: 'A GET on /logout must not log out.');

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Se déconnecter')->form());
        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();
    }

    private function submitLogin(KernelBrowser $client, string $email, string $password, bool $rememberMe = false): void
    {
        $crawler = $client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        if ($rememberMe) {
            $rememberMeField = $form['_remember_me'];
            if (!$rememberMeField instanceof ChoiceFormField) {
                self::fail('The remember me checkbox is missing.');
            }
            $rememberMeField->tick();
        }

        $client->submit($form);
    }
}
