<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Demo dataset (CDC §8 « Jeu d'essai »): one account per profile, all with
 * UserFactory::DEFAULT_PASSWORD. Requests, categories and collection points come with their features.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function build(): void
    {
        UserFactory::createOne(['email' => 'particulier@pharenos.test', 'firstName' => 'Camille', 'lastName' => 'Martin']);
        UserFactory::new()->unverified()->create(['email' => 'non-verifie@pharenos.test', 'firstName' => 'Léa', 'lastName' => 'Bernard']);
        UserFactory::new()->collector()->create(['email' => 'collecteur@pharenos.test', 'firstName' => 'Karim', 'lastName' => 'Dubois']);
        UserFactory::new()->admin()->create(['email' => 'admin@pharenos.test', 'firstName' => 'Admin', 'lastName' => 'Pharenos']);
        UserFactory::new()->suspended()->create(['email' => 'suspendu@pharenos.test']);

        UserFactory::createMany(10);
    }
}
