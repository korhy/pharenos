<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\DeviceCategory;
use App\Enum\CollectionPointType;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Demo dataset (CDC §8 « Jeu d'essai »): one account per profile, all with
 * UserFactory::DEFAULT_PASSWORD, the device categories with their prices and a few collection
 * points. Requests come with their feature. Loaded without a logged-in admin: no admin log entry.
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

        $this->buildReferentials();
    }

    private function buildReferentials(): void
    {
        /** @var array<string, DeviceCategory> $categories */
        $categories = [];
        foreach ([
            ['Smartphone', 'Téléphones mobiles et smartphones', 500, false, true],
            ['Tablette', 'Tablettes tactiles et liseuses', 800, false, true],
            ['Ordinateur portable', 'Ordinateurs portables et ultraportables', 1250, false, true],
            ['Ordinateur de bureau', 'Tours, mini-PC et tout-en-un', 2000, true, true],
            ['Écran', 'Écrans d’ordinateur et téléviseurs de petite taille', 1500, true, true],
            ['Imprimante', 'Imprimantes et scanners', 1800, true, true],
            ['Petit électroménager', 'Cafetières, grille-pain, bouilloires', 600, false, true],
            ['Minitel', 'Terminaux Minitel (collecte arrêtée)', 300, false, false],
        ] as [$name, $description, $priceCents, $isBulky, $isActive]) {
            $categories[$name] = DeviceCategoryFactory::createOne([
                'name' => $name,
                'description' => $description,
                'priceCents' => $priceCents,
                'isBulky' => $isBulky,
                'isActive' => $isActive,
            ]);
        }

        $all = array_values($categories);
        $small = [$categories['Smartphone'], $categories['Tablette'], $categories['Ordinateur portable'], $categories['Petit électroménager']];

        foreach ([
            ['Déchetterie de Paris 15e', CollectionPointType::Dechetterie, '27 rue Olivier de Serres', '75015', 'Paris', '48.8340000', '2.3000000', 'Lun-Sam 9h-18h', $all],
            ['Déchetterie de Lyon 7e', CollectionPointType::Dechetterie, '15 rue Challemel-Lacour', '69007', 'Lyon', '45.7370000', '4.8350000', 'Lun-Sam 8h30-18h', $all],
            ['Recyclerie La Boucle', CollectionPointType::RecyclingCenter, '4 quai de la Fosse', '44000', 'Nantes', '47.2120000', '-1.5630000', 'Mar-Sam 10h-18h', $small],
            ['Centre de recyclage Valo', CollectionPointType::RecyclingCenter, '12 avenue du Prado', '13006', 'Marseille', '43.2800000', '5.3850000', 'Lun-Ven 9h-17h', \array_slice($all, 0, 6)],
            ['Borne Carrefour Bordeaux', CollectionPointType::DropOffPoint, '25 rue Georges Bonnac', '33000', 'Bordeaux', '44.8420000', '-0.5800000', 'Tous les jours 9h-20h', $small],
            ['Point d’apport Lille Centre', CollectionPointType::DropOffPoint, '8 place de la République', '59000', 'Lille', '50.6310000', '3.0650000', 'Lun-Sam 10h-19h', \array_slice($small, 0, 2)],
        ] as [$name, $type, $street, $postalCode, $city, $latitude, $longitude, $hours, $accepted]) {
            CollectionPointFactory::createOne([
                'name' => $name,
                'type' => $type,
                'street' => $street,
                'postalCode' => $postalCode,
                'city' => $city,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'openingHours' => $hours,
                'acceptedCategories' => $accepted,
            ]);
        }
    }
}
