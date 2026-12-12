<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use App\Enum\UserStatus;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Accounts for tests and the demo dataset. `plainPassword` and `verified` are factory-only
 * attributes: the password is hashed with the real hasher, the flag goes through markAsVerified().
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Dev/test only, never a real secret: every demo account uses it (see README). */
    public const string DEFAULT_PASSWORD = 'pharenos-demo-password';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    public function unverified(): self
    {
        return $this->with(['verified' => false]);
    }

    public function suspended(): self
    {
        return $this->with(['status' => UserStatus::Suspended]);
    }

    public function anonymized(): self
    {
        return $this->with(['status' => UserStatus::Anonymized]);
    }

    public function collector(): self
    {
        return $this->with(['roles' => ['ROLE_COLLECTOR']]);
    }

    public function admin(): self
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'createdAt' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-6 months', '-1 day')),
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'roles' => [],
            'status' => UserStatus::Active,
            'plainPassword' => self::DEFAULT_PASSWORD,
            'verified' => true,
        ];
    }

    protected function initialize(): static
    {
        return $this
            ->instantiateWith(Instantiator::withConstructor()->allowExtra('plainPassword', 'verified'))
            ->afterInstantiate(function (User $user, array $attributes): void {
                /** @var string $plainPassword */
                $plainPassword = $attributes['plainPassword'];
                $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

                if (true === $attributes['verified']) {
                    $user->markAsVerified();
                }
            });
    }
}
