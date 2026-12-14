<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Enum\PickupStatus;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The summary (step 3) and the list of drafts to resume (US-1.7, US-3.2, US-3.4).
 */
final class PickupRequestSummaryTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClient();
    }

    #[TestDox('F22: the summary shows every device with its prices, the total, the address, the slots and the links to the steps')]
    public function testTheSummaryShowsTheWholeDraft(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', \sprintf('/requests/%d/summary', $draft->getId()));

        self::assertResponseIsSuccessful();
        $text = self::pageText($this->client);
        foreach ([
            'Ordinateur portable', 'Portable de bureau', '12,50 €', '25,00 €',
            'Écran', 'Écran 24 pouces', '30,00 €', '55,00 €',
            self::STREET, '69002', 'Lyon', 'Code 1234', '0612345678', 'Au troisième étage',
        ] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertSelectorExists(\sprintf('a[href="/requests/%d/items"]', $draft->getId()));
        self::assertSelectorExists(\sprintf('a[href="/requests/%d/location"]', $draft->getId()));
        self::assertMatchesRegularExpression('/09[:h]00.*12[:h]00/u', $text);
        self::assertMatchesRegularExpression('/14[:h]00.*18[:h]00/u', $text);
        self::assertGreaterThan(0, $crawler->filter('form')->count());
    }

    #[TestDox('F23: a deactivated category is reported on the summary, with the device to modify')]
    public function testADeactivatedCategoryIsReported(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::completeDraft($user, $laptop, $screen);
        $managed = self::reloadCategory(self::idOf($screen));
        $managed->setIsActive(false);
        self::entityManager()->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', \sprintf('/requests/%d/summary', $draft->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'Écran 24 pouces');
    }

    #[TestDox('F24: the summary of a draft without step 2 redirects to step 2')]
    public function testAnIncompleteDraftRedirectsToTheLocationStep(): void
    {
        ['laptop' => $laptop] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = self::stepOneDraft($user, $laptop);
        $this->client->loginUser($user);

        $this->client->request('GET', \sprintf('/requests/%d/summary', $draft->getId()));

        self::assertResponseRedirects(\sprintf('/requests/%d/location', $draft->getId()));
    }

    #[TestDox('F25: « Nouvelle demande » lists only the requester\'s drafts with a link to the step where they stopped')]
    public function testTheDraftsAreListedForResuming(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $stepOne = self::stepOneDraft($user, $laptop, ['createdAt' => new \DateTimeImmutable('2027-01-02 09:00:00', new \DateTimeZone('Europe/Paris'))]);
        $complete = self::completeDraft($user, $laptop, $screen, false, ['createdAt' => new \DateTimeImmutable('2027-01-03 09:00:00', new \DateTimeZone('Europe/Paris'))]);
        PickupRequestFactory::createOne(['requester' => $user, 'status' => PickupStatus::Published, 'reference' => 'PH-ABCD2345', 'street' => 'Rue Publiée', 'city' => 'Brest']);
        $stranger = UserFactory::createOne();
        self::completeDraft($stranger, $laptop, $screen, false, ['city' => 'Marseille']);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/new');

        self::assertResponseIsSuccessful();
        $links = $crawler->selectLink('Reprendre')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
        sort($links);
        $expected = [\sprintf('/requests/%d/location', $stepOne->getId()), \sprintf('/requests/%d/summary', $complete->getId())];
        sort($expected);
        self::assertSame($expected, $links);
        $text = self::pageText($this->client);
        self::assertStringContainsString('02/01/2027', $text);
        self::assertStringContainsString('03/01/2027', $text);
        self::assertStringContainsString('1 appareil', $text);
        self::assertStringContainsString('2 appareils', $text);
        self::assertStringContainsString('Lyon', $text);
        self::assertStringNotContainsString('Marseille', $text);
        self::assertStringNotContainsString('Brest', $text);
        self::assertSelectorExists('input[name="pickup_items[_token]"]');
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }
}
