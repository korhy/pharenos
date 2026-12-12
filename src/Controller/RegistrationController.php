<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use App\Security\EmailVerifier;
use App\Service\UserRegistrar;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

/**
 * Sign-up and email verification (CDC §7.I.C).
 */
final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRegistrar $userRegistrar,
        Security $security,
        ClockInterface $clock,
        RateLimiterFactoryInterface $registrationLimiter,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $user = new User($clock->now());
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if (!$registrationLimiter->create($request->getClientIp())->consume()->isAccepted()) {
                $this->addFlash('error', 'flash.too_many_attempts');

                return $this->render('registration/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            if ($form->isValid()) {
                /** @var string $plainPassword */
                $plainPassword = $form->get('plainPassword')->getData();
                $userRegistrar->register($user, $plainPassword);

                $this->addFlash('success', 'flash.registration.success');
                $security->login($user, 'form_login', 'main');

                return $this->redirectToRoute('app_home');
            }
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }

    /**
     * Opened from the email. The signed link carries the user id, so it works without a session.
     * Verifying is idempotent and the signature is the proof, so this GET is a deliberate
     * exception to « state changes are POST only » (ADR 0005).
     */
    #[Route('/verify/email', name: EmailVerifier::VERIFY_ROUTE, methods: ['GET'])]
    public function verifyEmail(Request $request, UserRepository $userRepository, EmailVerifier $emailVerifier, TranslatorInterface $translator): Response
    {
        $user = $userRepository->find($request->query->getInt('id'));
        if (null === $user) {
            $this->addFlash('error', 'flash.verify_email.invalid_link');

            return $this->redirectToRoute('app_home');
        }

        try {
            $emailVerifier->confirm($request, $user);
        } catch (VerifyEmailExceptionInterface $exception) {
            $this->addFlash('error', $translator->trans($exception->getReason(), [], 'VerifyEmailBundle'));

            return $this->redirectToRoute('app_home');
        }

        $this->addFlash('success', 'flash.verify_email.success');

        return $this->redirectToRoute(null === $this->getUser() ? 'app_login' : 'app_home');
    }

    #[Route('/verify/email/resend', name: 'app_verify_email_resend', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED')]
    #[IsCsrfTokenValid('resend_verification_email')]
    public function resendVerificationEmail(EmailVerifier $emailVerifier, RateLimiterFactoryInterface $verificationEmailLimiter): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || $user->isVerified()) {
            return $this->redirectToRoute('app_home');
        }

        if (!$verificationEmailLimiter->create($user->getUserIdentifier())->consume()->isAccepted()) {
            $this->addFlash('error', 'flash.too_many_attempts');

            return $this->redirectToRoute('app_home');
        }

        $emailVerifier->sendVerificationEmail($user);
        $this->addFlash('success', 'flash.verify_email.resent');

        return $this->redirectToRoute('app_home');
    }
}
