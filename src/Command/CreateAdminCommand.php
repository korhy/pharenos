<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Form\Type\NewPasswordType;
use App\Service\UserRegistrar;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Admin accounts are never created by public sign-up (CDC §6): this command, or another admin.
 */
#[AsCommand(name: 'app:user:create-admin', description: 'Create a verified administrator account')]
final readonly class CreateAdminCommand
{
    public function __construct(
        private UserRegistrar $userRegistrar,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Email address')] string $email,
        #[Argument(description: 'First name')] string $firstName,
        #[Argument(description: 'Last name')] string $lastName,
    ): int {
        $user = (new User($this->clock->now()))
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName);

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error(\sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::FAILURE;
        }

        $plainPassword = (string) $io->askHidden('Password (12 characters minimum)', function (?string $value): string {
            $violations = $this->validator->validate($value, [
                new Assert\NotBlank(),
                new Assert\Length(min: NewPasswordType::MIN_LENGTH, max: 4096),
                new Assert\NotCompromisedPassword(),
            ]);
            if (\count($violations) > 0) {
                throw new \RuntimeException((string) $violations->get(0)->getMessage());
            }

            return (string) $value;
        });

        $this->userRegistrar->createAdmin($user, $plainPassword);
        $io->success(\sprintf('Administrator %s created.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
