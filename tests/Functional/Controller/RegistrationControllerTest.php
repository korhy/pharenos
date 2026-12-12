<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\UserFactory;
use App\Repository\UserRepository;
use App\Tests\Functional\FreshClientTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpFoundation\Response;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Sign-up and email verification (CDC §7.I.C).
 */
final class RegistrationControllerTest extends WebTestCase
{
    use Factories;
    use FreshClientTrait;

    private const string VALID_PASSWORD = 'un-mot-de-passe-solide';

    public function testSignUpCreatesAnUnverifiedAccountLogsInAndSendsTheVerificationEmail(): void
    {
        $client = self::createClientWithFreshIp();

        $this->submitRegistration($client, ['registration_form[email]' => ' Camille.Martin@Example.com ']);

        self::assertResponseRedirects('/');
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailAddressContains($email, 'to', 'camille.martin@example.com');
        self::assertEmailHtmlBodyContains($email, '/verify/email?');

        $user = static::getContainer()->get(UserRepository::class)->findOneByEmail('camille.martin@example.com');
        self::assertNotNull($user);
        self::assertFalse($user->isVerified());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame(self::VALID_PASSWORD, $user->getPassword());

        $client->followRedirect();
        self::assertSelectorTextContains('header', 'Se déconnecter');
        self::assertSelectorTextContains('[data-slot="alert"]', 'Vérifiez votre adresse email');
    }

    public function testAnEmailAlreadyRegisteredIsRefusedWithAFieldError(): void
    {
        $client = self::createClientWithFreshIp();
        UserFactory::createOne(['email' => 'deja@example.com']);

        $this->submitRegistration($client, ['registration_form[email]' => 'DEJA@example.com']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#registration_form_email_error', 'Un compte existe déjà avec cette adresse email.');
        self::assertSelectorExists('#registration_form_email[aria-invalid="true"][aria-describedby~="registration_form_email_error"]');
        self::assertQueuedEmailCount(0);
    }

    public function testAPasswordShorterThanTwelveCharactersIsRefused(): void
    {
        $client = self::createClientWithFreshIp();

        $this->submitRegistration($client, [
            'registration_form[plainPassword][first]' => 'trop-court1',
            'registration_form[plainPassword][second]' => 'trop-court1',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#registration_form_plainPassword_first_error', 'au moins 12 caractères');
    }

    public function testBothPasswordsMustMatch(): void
    {
        $client = self::createClientWithFreshIp();

        $this->submitRegistration($client, ['registration_form[plainPassword][second]' => 'un-autre-mot-de-passe']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#registration_form_plainPassword_first_error', 'ne sont pas identiques');
    }

    public function testTheTermsMustBeAccepted(): void
    {
        $client = self::createClientWithFreshIp();

        $this->submitRegistration($client, [], acceptTerms: false);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#registration_form_agreeTerms_error', 'conditions générales');
    }

    public function testSignUpIsRateLimitedPerIp(): void
    {
        $client = self::createClientWithFreshIp();

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->submitRegistration($client, ['registration_form[firstName]' => ''], acceptTerms: false);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->submitRegistration($client, ['registration_form[firstName]' => ''], acceptTerms: false);
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertSelectorTextContains('[role="alert"]', 'Trop de tentatives');
    }

    public function testTheSignedLinkVerifiesTheAccountWithoutBeingLoggedIn(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->unverified()->create();

        $client->request('GET', $this->signedVerificationUrl($user->getId(), $user->getEmail()));

        self::assertResponseRedirects('/login');
        self::assertTrue(static::getContainer()->get(UserRepository::class)->find($user->getId())?->isVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Votre adresse email est vérifiée.');
    }

    public function testATamperedLinkDoesNotVerifyTheAccount(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->unverified()->create();

        $client->request('GET', $this->signedVerificationUrl($user->getId(), $user->getEmail()).'0');

        self::assertResponseRedirects('/');
        self::assertFalse(static::getContainer()->get(UserRepository::class)->find($user->getId())?->isVerified());
    }

    public function testALinkSignedForAnotherEmailDoesNotVerifyTheAccount(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->unverified()->create();

        $client->request('GET', $this->signedVerificationUrl($user->getId(), 'autre@example.com'));

        self::assertResponseRedirects('/');
        self::assertFalse(static::getContainer()->get(UserRepository::class)->find($user->getId())?->isVerified());
    }

    public function testResendingTheVerificationEmailRequiresAPostWithACsrfToken(): void
    {
        $client = self::createClientWithFreshIp();
        $user = UserFactory::new()->unverified()->create();
        $client->loginUser($user);

        $client->request('GET', '/verify/email/resend');
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Renvoyer le lien')->form());

        self::assertResponseRedirects('/');
        self::assertQueuedEmailCount(1);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function submitRegistration(KernelBrowser $client, array $overrides, bool $acceptTerms = true): void
    {
        $crawler = $client->request('GET', '/register');
        $form = $crawler->selectButton('Créer mon compte')->form();
        $form->setValues(array_merge([
            'registration_form[firstName]' => 'Camille',
            'registration_form[lastName]' => 'Martin',
            'registration_form[email]' => \sprintf('camille.%s@example.com', bin2hex(random_bytes(4))),
            'registration_form[plainPassword][first]' => self::VALID_PASSWORD,
            'registration_form[plainPassword][second]' => self::VALID_PASSWORD,
        ], $overrides));
        if ($acceptTerms) {
            $terms = $form['registration_form[agreeTerms]'];
            if (!$terms instanceof ChoiceFormField) {
                self::fail('The terms checkbox is missing.');
            }
            $terms->tick();
        }

        $client->submit($form);
    }

    private function signedVerificationUrl(?int $userId, string $email): string
    {
        $signature = static::getContainer()->get(VerifyEmailHelperInterface::class)
            ->generateSignature('app_verify_email', (string) $userId, $email, ['id' => (string) $userId]);

        return $signature->getSignedUrl();
    }
}
