<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\DeviceCategory;
use App\Entity\User;
use App\Enum\CollectionPointType;
use App\Enum\ItemCondition;
use App\Enum\PickupStatus;
use App\Enum\VehicleType;
use App\Factory\AvailabilitySlotFactory;
use App\Factory\CollectionPointFactory;
use App\Factory\CollectorProfileFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PaymentFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\StatusHistoryFactory;
use App\Factory\UserFactory;
use App\Pricing\PriceCalculator;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Demo dataset (CDC §8 « Jeu d'essai »): one account per profile, all with
 * UserFactory::DEFAULT_PASSWORD, the device categories with their prices and a few collection
 * points. One draft, two paid published requests and one cancelled and refunded request for the particulier
 * account; other statuses come with their transitions. Loaded without a logged-in admin: no admin log entry.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function build(): void
    {
        $requester = UserFactory::createOne(['email' => 'particulier@pharenos.test', 'firstName' => 'Camille', 'lastName' => 'Martin']);
        UserFactory::new()->unverified()->create(['email' => 'non-verifie@pharenos.test', 'firstName' => 'Léa', 'lastName' => 'Bernard']);
        $admin = UserFactory::new()->admin()->create(['email' => 'admin@pharenos.test', 'firstName' => 'Admin', 'lastName' => 'Pharenos']);
        $collector = UserFactory::new()->collector()->create(['email' => 'collecteur@pharenos.test', 'firstName' => 'Karim', 'lastName' => 'Dubois']);
        // The `acct_demo_…` accounts do not exist at Stripe: their Stripe buttons answer « indisponible ».
        CollectorProfileFactory::new()->approved()->create(['user' => $collector, 'validatedBy' => $admin, 'validatedAt' => new \DateTimeImmutable('-3 days'), 'paymentAccountId' => 'acct_demo_collector', 'payoutsEnabled' => true, 'siret' => '73282932000074', 'postalCode' => '69002', 'city' => 'Lyon', 'latitude' => '45.7640000', 'longitude' => '4.8357000', 'radiusKm' => 20, 'vehicleType' => VehicleType::Van]);
        $applicant = UserFactory::createOne(['email' => 'candidat@pharenos.test', 'firstName' => 'Inès', 'lastName' => 'Moreau']);
        CollectorProfileFactory::createOne(['user' => $applicant, 'siret' => '55208131766522', 'postalCode' => '44000', 'city' => 'Nantes', 'latitude' => '47.2184000', 'longitude' => '-1.5536000', 'vehicleType' => VehicleType::CargoBike]);
        $readyApplicant = UserFactory::createOne(['email' => 'candidat-pret@pharenos.test', 'firstName' => 'Hugo', 'lastName' => 'Leroy']);
        CollectorProfileFactory::createOne(['user' => $readyApplicant, 'siret' => '44306184100047', 'postalCode' => '33000', 'city' => 'Bordeaux', 'latitude' => '44.8378000', 'longitude' => '-0.5792000', 'paymentAccountId' => 'acct_demo_candidate', 'payoutsEnabled' => true]);
        $refused = UserFactory::createOne(['email' => 'refuse@pharenos.test', 'firstName' => 'Manon', 'lastName' => 'Girard']);
        CollectorProfileFactory::new()->rejected('Le numéro SIRET ne correspond pas à votre activité.')->create(['user' => $refused, 'siret' => '40483304800022', 'postalCode' => '59000', 'city' => 'Lille', 'latitude' => '50.6292000', 'longitude' => '3.0573000', 'paymentAccountId' => 'acct_demo_refused', 'payoutsEnabled' => true]);
        UserFactory::new()->suspended()->create(['email' => 'suspendu@pharenos.test']);

        UserFactory::createMany(10);

        $categories = $this->buildReferentials();
        $this->buildRequests($requester, $categories);
    }

    /**
     * One draft, two published requests (paid) and one cancelled and refunded, for the requester account.
     * The other statuses come with their transitions.
     *
     * @param array<string, DeviceCategory> $categories
     */
    private function buildRequests(User $requester, array $categories): void
    {
        $calculator = new PriceCalculator();
        $zone = new \DateTimeZone('Europe/Paris');
        $now = new \DateTimeImmutable('now', $zone);

        $draft = PickupRequestFactory::createOne(['requester' => $requester, 'createdAt' => $now->modify('-1 day'), 'street' => '12 rue de la République', 'postalCode' => '69002', 'city' => 'Lyon']);
        PickupItemFactory::createOne(['pickupRequest' => $draft, 'deviceCategory' => $categories['Smartphone'], 'label' => 'Vieux smartphone', 'quantity' => 2, 'condition' => ItemCondition::OutOfOrder]);
        AvailabilitySlotFactory::createOne(['pickupRequest' => $draft, 'startAt' => $now->modify('+3 days')->setTime(9, 0), 'endAt' => $now->modify('+3 days')->setTime(12, 0)]);

        // Their payments do not exist at Stripe: cancelling a published one shows a failed refund.
        foreach ([
            ['PH-DEMO0001', 'Nantes', '44000', '47.2184000', '-1.5536000', [['Ordinateur portable', 'Portable de bureau', 1, ItemCondition::Working], ['Écran', 'Écran 24 pouces', 1, ItemCondition::OutOfOrder]]],
            ['PH-DEMO0002', 'Lille', '59000', '50.6292000', '3.0573000', [['Tablette', 'Tablette familiale', 2, ItemCondition::Working]]],
            ['PH-DEMO0003', 'Bordeaux', '33000', '44.8378000', '-0.5792000', [['Imprimante', 'Imprimante de salon', 1, ItemCondition::OutOfOrder]]],
        ] as [$reference, $city, $postalCode, $latitude, $longitude, $lines]) {
            $cancelled = 'PH-DEMO0003' === $reference;
            $request = PickupRequestFactory::createOne([
                'requester' => $requester,
                'status' => $cancelled ? PickupStatus::Cancelled : PickupStatus::Published,
                'cancelReason' => $cancelled ? 'J’ai donné l’imprimante à un voisin.' : null,
                'cancelledAt' => $cancelled ? $now->modify('-1 day') : null,
                'reference' => $reference,
                'createdAt' => $now->modify('-2 days'),
                'publishedAt' => $now->modify('-2 days'),
                'street' => '3 place du Marché',
                'postalCode' => $postalCode,
                'city' => $city,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]);
            $items = [];
            foreach ($lines as [$categoryName, $label, $quantity, $condition]) {
                $items[] = PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $categories[$categoryName], 'label' => $label, 'quantity' => $quantity, 'condition' => $condition, 'unitPriceCents' => $categories[$categoryName]->getPriceCents()]);
            }
            AvailabilitySlotFactory::createOne(['pickupRequest' => $request, 'startAt' => $now->modify('+5 days')->setTime(14, 0), 'endAt' => $now->modify('+5 days')->setTime(18, 0)]);
            $total = $calculator->itemsTotal($items);
            $split = $calculator->split($total, 20);
            $payment = $cancelled
                ? PaymentFactory::new()->refunded()->with(['refundId' => 're_test_demo_'.strtolower($reference), 'refundRequestedAt' => $now->modify('-1 day'), 'refundedAt' => $now->modify('-1 day')])
                : PaymentFactory::new()->paid();
            $payment->create([
                'pickupRequest' => $request,
                'amountCents' => $total,
                'platformFeeCents' => $split['fee'],
                'collectorAmountCents' => $split['collector'],
                'checkoutSessionId' => 'cs_test_demo_'.strtolower($reference),
                'paymentIntentId' => 'pi_test_demo_'.strtolower($reference),
                'paidAt' => $now->modify('-2 days'),
            ]);
            if ($cancelled) {
                StatusHistoryFactory::createOne(['pickupRequest' => $request, 'createdAt' => $now->modify('-2 days')]);
                StatusHistoryFactory::createOne(['pickupRequest' => $request, 'actor' => $requester, 'fromStatus' => PickupStatus::Published, 'toStatus' => PickupStatus::Cancelled, 'createdAt' => $now->modify('-1 day')]);
            }
        }
    }

    /**
     * @return array<string, DeviceCategory>
     */
    private function buildReferentials(): array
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

        return $categories;
    }
}
