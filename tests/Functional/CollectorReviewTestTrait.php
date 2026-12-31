<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Factory\CollectorProfileFactory;
use App\Factory\UserFactory;

/**
 * Candidates and collectors shared by the collector-review functional tests (spec 007).
 */
trait CollectorReviewTestTrait
{
    use CollectorTestTrait;

    /**
     * @param array<string, mixed> $attributes overrides of the profile attributes
     */
    private static function candidate(bool $ready = true, array $attributes = []): CollectorProfile
    {
        $factory = CollectorProfileFactory::new();

        return ($ready ? $factory->readyForPayouts() : $factory)->create($attributes + ['siret' => self::randomTestSiret()]);
    }

    /**
     * @param array<string, mixed> $attributes overrides of the profile attributes
     */
    private static function approvedCollector(?User $admin = null, array $attributes = []): CollectorProfile
    {
        return CollectorProfileFactory::new()->approved()->readyForPayouts()->create($attributes + [
            'user' => UserFactory::new()->collector(),
            'siret' => self::randomTestSiret(),
            'validatedAt' => new \DateTimeImmutable('2026-12-03 11:00:00'),
            'validatedBy' => $admin ?? UserFactory::new()->admin(),
        ]);
    }

    private static function randomTestSiret(): string
    {
        // The Luhn key is irrelevant here: these profiles are never validated by a form.
        return (string) random_int(10_000_000_000_000, 99_999_999_999_999);
    }

    /**
     * What a decision changes.
     *
     * @return array<string, mixed>
     */
    private static function reviewState(?int $profileId): array
    {
        $profile = self::reload(CollectorProfile::class, $profileId);
        self::assertInstanceOf(CollectorProfile::class, $profile);
        $roles = $profile->getUser()->getRoles();
        sort($roles);

        return [
            'status' => $profile->getStatus()->value,
            'validatedAt' => $profile->getValidatedAt()?->format('Y-m-d H:i:s'),
            'validatedBy' => $profile->getValidatedBy()?->getId(),
            'reason' => $profile->getRejectionReason(),
            'roles' => $roles,
        ];
    }
}
