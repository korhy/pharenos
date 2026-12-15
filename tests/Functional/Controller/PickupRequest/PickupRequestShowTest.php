<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\PickupRequest;

use App\Entity\AvailabilitySlot;
use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\AvailabilitySlotFactory;
use App\Factory\CollectionPointFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PaymentFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\FreshClientTrait;
use App\Tests\Functional\PickupRequestTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Zenstruck\Foundry\Test\Factories;

/**
 * Request detail for its author (spec 003, US-3). The timeline is the `ol` of the main content, one
 * `li` per step, the current step carries `aria-current="step"`.
 *
 * Reference request: published, PH-AAAAAAAA, created 2027-01-04 10:00, paid 5 500 c, history
 * draft -> published on 2027-01-05 09:00.
 */
final class PickupRequestShowTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use FreshClientTrait;
    use PickupRequestTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime(self::frozenNow());
        $this->client = self::createClientWithFreshIp();
        $this->client->disableReboot();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function kindProvider(): iterable
    {
        yield 'published request' => ['published'];
        yield 'draft' => ['draft'];
    }

    #[DataProvider('kindProvider')]
    #[TestDox('F24: an anonymous visitor is redirected to the login')]
    public function testAnonymousIsRedirectedToTheLogin(string $kind): void
    {
        [, $request] = $this->referenceRequest($kind);

        $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseRedirects('/login');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strangerProvider(): iterable
    {
        foreach (['other requester', 'collector', 'administrator'] as $who) {
            foreach (['published', 'draft'] as $kind) {
                yield \sprintf('%s on a %s request', $who, $kind) => [$who, $kind];
            }
        }
    }

    #[DataProvider('strangerProvider')]
    #[TestDox('F25: another requester, a collector or an administrator gets 403 and learns nothing')]
    public function testStrangersGetForbiddenWithoutLeak(string $who, string $kind): void
    {
        // Debug off: the body is the production error page, not the debug page that echoes the data.
        self::ensureKernelShutdown();
        $this->client = self::createClient(['debug' => false], [
            'REMOTE_ADDR' => \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)),
        ]);
        $this->client->disableReboot();
        [, $request] = $this->referenceRequest($kind);
        $stranger = match ($who) {
            'collector' => UserFactory::new()->collector()->create(),
            'administrator' => UserFactory::new()->admin()->create(),
            default => UserFactory::createOne(),
        };
        $this->client->loginUser($stranger);

        $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $body = (string) $this->client->getResponse()->getContent();
        foreach (['PH-AAAAAAAA', '5 rue Victor Hugo', '69002', 'Lyon', '0612345678', 'Code 1234', 'Au troisième étage', 'Portable de bureau'] as $secret) {
            self::assertStringNotContainsString($secret, $body);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownIdProvider(): iterable
    {
        yield 'unknown id' => ['/requests/999999'];
        yield 'not an id' => ['/requests/abc'];
    }

    #[DataProvider('unknownIdProvider')]
    #[TestDox('F26: an unknown request is a 404')]
    public function testUnknownRequest(string $url): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function draftStepProvider(): iterable
    {
        yield 'no device' => ['empty', 'items'];
        yield 'devices, no address' => ['step one', 'location'];
        yield 'complete' => ['complete', 'summary'];
    }

    #[DataProvider('draftStepProvider')]
    #[TestDox('F27: the detail of a draft redirects its author to the current step')]
    public function testDraftRedirectsToItsStep(string $kind, string $step): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::createOne();
        $draft = match ($kind) {
            'empty' => PickupRequestFactory::createOne(['requester' => $user, 'street' => null, 'postalCode' => null, 'city' => null, 'latitude' => null, 'longitude' => null]),
            'step one' => self::stepOneDraft($user, $laptop),
            default => self::completeDraft($user, $laptop, $screen),
        };
        $this->client->loginUser($user);

        $this->client->request('GET', '/requests/'.$draft->getId());

        self::assertResponseRedirects(\sprintf('/requests/%d/%s', $draft->getId(), $step), Response::HTTP_FOUND);
    }

    #[TestDox('F28: the detail shows reference, date, status, amount, devices, address, slots, and nothing reserved to later statuses')]
    public function testPublishedRequestContent(): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $this->client->loginUser($user);

        $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseIsSuccessful();
        $text = self::pageText($this->client);
        foreach (['PH-AAAAAAAA', '04/01/2027', 'Publiée', '55,00 €'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertMatchesRegularExpression('/Ordinateur portable.*Portable de bureau.*\b2\b.*Fonctionnel/u', $text);
        self::assertMatchesRegularExpression('/Écran.*Écran 24 pouces.*\b1\b.*Hors service/u', $text);
        foreach (['5 rue Victor Hugo', '69002', 'Lyon', 'Code 1234', '0612345678', 'Au troisième étage', '10/01/2027', '09:00', '12:00', '14:00', '18:00'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        foreach (['Créneau retenu', 'Karim', 'Point de collecte', 'Motif'] as $absent) {
            self::assertStringNotContainsString($absent, $text);
        }
    }

    #[TestDox('F29: the timeline of a published request has five steps, the first current and dated, the others undated')]
    public function testPublishedTimeline(): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $steps = self::timeline($crawler);
        self::assertCount(5, $steps);
        foreach (['Publiée', 'Acceptée', 'Collectée', 'Déposée', 'Clôturée'] as $index => $label) {
            self::assertStringContainsString($label, $steps[$index]);
        }
        self::assertStringContainsString('05/01/2027', $steps[0]);
        self::assertSame([0], self::currentIndexes($crawler));
        foreach ([1, 2, 3, 4] as $index) {
            self::assertDoesNotMatchRegularExpression('#\d{2}/\d{2}/\d{4}#', $steps[$index]);
        }
    }

    #[TestDox('F30: an accepted request shows the chosen slot, the collector\'s first name only, and a dated timeline')]
    public function testAcceptedRequest(): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $this->moveTo($request, PickupStatus::Accepted, ['acceptedAt' => self::at('2027-01-06 09:00:00')]);
        self::historyRow($request, PickupStatus::Published, PickupStatus::Accepted, '2027-01-06 09:00:00');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $text = self::pageText($this->client);
        self::assertTrue(self::slotIsMarkedChosen($text, '14:00'));
        self::assertFalse(self::slotIsMarkedChosen($text, '09:00'));
        self::assertStringContainsString('Karim', $text);
        foreach (['Benali', 'karim@example.com', 'Déchetterie de Gerland'] as $absent) {
            self::assertStringNotContainsString($absent, $text);
        }
        $steps = self::timeline($crawler);
        self::assertStringContainsString('05/01/2027', $steps[0]);
        self::assertStringContainsString('06/01/2027', $steps[1]);
        self::assertSame([1], self::currentIndexes($crawler));
    }

    /**
     * @return iterable<string, array{PickupStatus, int, string}>
     */
    public static function advancedStatusProvider(): iterable
    {
        yield 'collected' => [PickupStatus::Collected, 2, 'Collectée'];
        yield 'deposited' => [PickupStatus::Deposited, 3, 'Déposée'];
        yield 'closed' => [PickupStatus::Closed, 4, 'Clôturée'];
    }

    #[DataProvider('advancedStatusProvider')]
    #[TestDox('F31: from collected on, the slot and collector show; the collection point from deposited on; the current step is marked')]
    public function testAdvancedStatuses(PickupStatus $status, int $currentIndex, string $currentLabel): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $attributes = ['acceptedAt' => self::at('2027-01-06 09:00:00')];
        $point = null;
        if (\in_array($status, [PickupStatus::Deposited, PickupStatus::Closed], true)) {
            $point = CollectionPointFactory::createOne(['name' => 'Déchetterie de Gerland', 'city' => 'Villeurbanne']);
            $attributes['collectionPoint'] = $point;
        }
        $this->moveTo($request, $status, $attributes);
        $previous = PickupStatus::Published;
        foreach ([PickupStatus::Accepted, PickupStatus::Collected, PickupStatus::Deposited, PickupStatus::Closed] as $index => $step) {
            self::historyRow($request, $previous, $step, \sprintf('2027-01-%02d 09:00:00', 6 + $index));
            $previous = $step;
            if ($step === $status) {
                break;
            }
        }
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $text = self::pageText($this->client);
        self::assertTrue(self::slotIsMarkedChosen($text, '14:00'));
        self::assertStringContainsString('Karim', $text);
        if (null === $point) {
            self::assertStringNotContainsString('Déchetterie de Gerland', $text);
        } else {
            self::assertStringContainsString('Déchetterie de Gerland', $text);
            self::assertStringContainsString('Villeurbanne', $text);
        }
        self::assertSame([$currentIndex], self::currentIndexes($crawler));
        self::assertStringContainsString($currentLabel, self::timeline($crawler)[$currentIndex]);
        foreach (\array_slice(self::timeline($crawler), 0, $currentIndex + 1) as $step) {
            self::assertMatchesRegularExpression('#\d{2}/\d{2}/\d{4}#', $step);
        }
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function cancellationOriginProvider(): iterable
    {
        yield 'from accepted' => [PickupStatus::Accepted];
        yield 'from published' => [PickupStatus::Published];
    }

    #[DataProvider('cancellationOriginProvider')]
    #[TestDox('F32: a cancelled request shows its reason and a timeline ending on the dated "Annulée" step')]
    public function testCancelledRequest(PickupStatus $origin): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $this->moveTo($request, PickupStatus::Cancelled, ['cancelReason' => 'Je n\'ai plus l\'appareil', 'cancelledAt' => self::at('2027-01-07 09:00:00')]);
        if (PickupStatus::Accepted === $origin) {
            self::historyRow($request, PickupStatus::Published, PickupStatus::Accepted, '2027-01-06 09:00:00');
        }
        self::historyRow($request, $origin, PickupStatus::Cancelled, '2027-01-07 09:00:00');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        self::assertStringContainsString('Je n\'ai plus l\'appareil', self::pageText($this->client));
        $steps = self::timeline($crawler);
        $labels = PickupStatus::Accepted === $origin ? ['Publiée', 'Acceptée', 'Annulée'] : ['Publiée', 'Annulée'];
        self::assertCount(\count($labels), $steps);
        foreach ($labels as $index => $label) {
            self::assertStringContainsString($label, $steps[$index]);
            self::assertMatchesRegularExpression('#\d{2}/\d{2}/\d{4}#', $steps[$index]);
        }
        self::assertStringContainsString('07/01/2027', $steps[\count($steps) - 1]);
        self::assertSame([\count($steps) - 1], self::currentIndexes($crawler));
        foreach (['Collectée', 'Déposée', 'Clôturée'] as $absent) {
            self::assertStringNotContainsString($absent, self::pageText($this->client));
        }
    }

    #[TestDox('F33: an expired request ends its timeline on the dated "Expirée" step, with no cancellation reason')]
    public function testExpiredRequest(): void
    {
        [$user, $request] = $this->referenceRequest('published');
        $this->moveTo($request, PickupStatus::Expired);
        self::historyRow($request, PickupStatus::Published, PickupStatus::Expired, '2027-02-04 09:00:00');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $steps = self::timeline($crawler);
        self::assertCount(2, $steps);
        self::assertStringContainsString('Publiée', $steps[0]);
        self::assertStringContainsString('05/01/2027', $steps[0]);
        self::assertStringContainsString('Expirée', $steps[1]);
        self::assertStringContainsString('04/02/2027', $steps[1]);
        self::assertSame([1], self::currentIndexes($crawler));
        self::assertStringNotContainsString('Motif', self::pageText($this->client));
    }

    #[TestDox('F34: after a withdrawal the request is back to "Publiée", dated of the return, with no collector or chosen slot')]
    public function testWithdrawal(): void
    {
        [$user, $request] = $this->referenceRequest('published');
        self::historyRow($request, PickupStatus::Published, PickupStatus::Accepted, '2027-01-06 09:00:00');
        self::historyRow($request, PickupStatus::Accepted, PickupStatus::Published, '2027-01-07 09:00:00');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $steps = self::timeline($crawler);
        self::assertStringContainsString('07/01/2027', $steps[0]);
        self::assertSame([0], self::currentIndexes($crawler));
        self::assertStringContainsString('Acceptée', $steps[1]);
        self::assertDoesNotMatchRegularExpression('#\d{2}/\d{2}/\d{4}#', $steps[1]);
        $text = self::pageText($this->client);
        self::assertStringNotContainsString('Karim', $text);
        self::assertStringNotContainsString('Créneau retenu', $text);
    }

    #[TestDox('F35: a category deactivated after publication is still shown on the detail')]
    public function testDeactivatedCategoryIsStillShown(): void
    {
        [$user, $request, $screen] = $this->referenceRequest('published');
        $screen->setIsActive(false);
        self::entityManager()->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseIsSuccessful();
        $text = self::pageText($this->client);
        self::assertStringContainsString('Écran', $text);
        self::assertStringContainsString('Écran 24 pouces', $text);
    }

    #[TestDox('F36: an author who is also a collector sees the full detail of their own request')]
    public function testAuthorWhoIsACollector(): void
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $user = UserFactory::new()->collector()->create();
        $request = self::publishedRequest($user, $laptop, $screen, ['reference' => 'PH-AAAAAAAA', 'createdAt' => self::at('2027-01-04 10:00:00')]);
        self::historyRow($request, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 09:00:00');
        $this->client->loginUser($user);

        $this->client->request('GET', '/requests/'.$request->getId());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('PH-AAAAAAAA', self::pageText($this->client));
        self::assertStringContainsString('5 rue Victor Hugo', self::pageText($this->client));
    }

    /**
     * @return iterable<string, array{PickupStatus}>
     */
    public static function readOnlyStatusProvider(): iterable
    {
        yield 'published' => [PickupStatus::Published];
        yield 'accepted' => [PickupStatus::Accepted];
    }

    #[DataProvider('readOnlyStatusProvider')]
    #[TestDox('F37: the detail offers no edit link or form, only a way back to the list')]
    public function testDetailIsReadOnly(PickupStatus $status): void
    {
        [$user, $request] = $this->referenceRequest('published');
        if (PickupStatus::Published !== $status) {
            $this->moveTo($request, $status);
        }
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/requests/'.$request->getId());

        $main = $crawler->filter('main');
        $hrefs = $main->filter('a, form')->each(static fn (Crawler $node): string => (string) ($node->attr('href') ?? $node->attr('action')));
        foreach ($hrefs as $href) {
            self::assertDoesNotMatchRegularExpression('#/(items|location|summary|checkout|edit)(/|$|\?)#', $href);
        }
        self::assertCount(0, $main->filter('form[method="post"]'));
        $back = $main->selectLink('Retour à mes demandes');
        self::assertCount(1, $back);
        self::assertSame('/requests', $back->attr('href'));
    }

    #[TestDox('F38: the number of queries of the detail does not depend on the number of devices or slots')]
    public function testDetailQueryCountIsConstant(): void
    {
        $small = $this->depositedRequest(1, 1);
        $large = $this->depositedRequest(6, 5);

        $this->client->loginUser($small->getRequester());
        $this->client->request('GET', '/requests/'.$small->getId());
        $smallCount = $this->queryCount('/requests/'.$small->getId());
        $this->client->loginUser($large->getRequester());
        $largeCount = $this->queryCount('/requests/'.$large->getId());

        self::assertSame($smallCount, $largeCount);
    }

    private function queryCount(string $url): int
    {
        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        /** @var DoctrineDataCollector $collector */
        $collector = $profile->getCollector('db');

        return $collector->getQueryCount();
    }

    /**
     * A deposited request with a collector, a collection point, a payment, 4 history rows,
     * $itemCount items on up to 3 categories and $slotCount slots.
     */
    private function depositedRequest(int $itemCount, int $slotCount): PickupRequest
    {
        $categories = [DeviceCategoryFactory::createOne(), DeviceCategoryFactory::createOne(), DeviceCategoryFactory::createOne()];
        $requester = UserFactory::createOne();
        $request = PickupRequestFactory::createOne([
            'requester' => $requester,
            'status' => PickupStatus::Deposited,
            'reference' => \sprintf('PH-D%07d', random_int(0, 9_999_999)),
            'collector' => UserFactory::new()->collector()->create(),
            'collectionPoint' => CollectionPointFactory::createOne(),
            'createdAt' => self::at('2027-01-04 10:00:00'),
        ]);
        for ($i = 0; $i < $itemCount; ++$i) {
            PickupItemFactory::createOne(['pickupRequest' => $request, 'deviceCategory' => $categories[$i % 3], 'unitPriceCents' => 1000]);
        }
        for ($i = 0; $i < $slotCount; ++$i) {
            AvailabilitySlotFactory::createOne([
                'pickupRequest' => $request,
                'startAt' => self::at(\sprintf('2027-01-%02d 09:00:00', 10 + $i)),
                'endAt' => self::at(\sprintf('2027-01-%02d 12:00:00', 10 + $i)),
                'isSelected' => 0 === $i,
            ]);
        }
        PaymentFactory::createOne(['pickupRequest' => $request, 'status' => PaymentStatus::Paid, 'paidAt' => self::frozenNow()]);
        self::historyRow($request, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 09:00:00');
        self::historyRow($request, PickupStatus::Published, PickupStatus::Accepted, '2027-01-06 09:00:00');
        self::historyRow($request, PickupStatus::Accepted, PickupStatus::Collected, '2027-01-07 09:00:00');
        self::historyRow($request, PickupStatus::Collected, PickupStatus::Deposited, '2027-01-08 09:00:00');

        return $request;
    }

    /**
     * The reference request of author A (kind "published"), or one of the drafts of A ("draft"),
     * with the history draft -> published for the published one.
     *
     * @return array{User, PickupRequest, DeviceCategory}
     */
    private function referenceRequest(string $kind): array
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();
        $author = UserFactory::createOne();
        if ('draft' === $kind) {
            $request = self::completeDraft($author, $laptop, $screen);

            return [$author, $request, $screen];
        }
        $request = self::publishedRequest($author, $laptop, $screen, ['reference' => 'PH-AAAAAAAA', 'createdAt' => self::at('2027-01-04 10:00:00')]);
        self::historyRow($request, PickupStatus::Draft, PickupStatus::Published, '2027-01-05 09:00:00');

        return [$author, $request, $screen];
    }

    /**
     * Sets a status (and attributes) by factory: test data, the application makes no transition here.
     * For the statuses from Accepted on, also gives the request its collector (Karim Benali) and
     * marks the 14:00-18:00 slot as chosen.
     *
     * @param array<string, mixed> $attributes
     */
    private function moveTo(PickupRequest $request, PickupStatus $status, array $attributes = []): void
    {
        $request->setStatus($status);
        $em = self::entityManager();
        if (\in_array($status, [PickupStatus::Accepted, PickupStatus::Collected, PickupStatus::Deposited, PickupStatus::Closed], true)) {
            $collector = UserFactory::new()->collector()->create(['firstName' => 'Karim', 'lastName' => 'Benali', 'email' => 'karim@example.com']);
            $attributes['collector'] = $collector;
            foreach ($em->getRepository(AvailabilitySlot::class)->findBy(['pickupRequest' => $request]) as $slot) {
                if ('14:00' === $slot->getStartAt()->format('H:i')) {
                    (new \ReflectionProperty($slot, 'isSelected'))->setValue($slot, true);
                }
            }
        }
        foreach ($attributes as $property => $value) {
            (new \ReflectionProperty(PickupRequest::class, $property))->setValue($request, $value);
        }
        $em->flush();
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('Europe/Paris'));
    }

    /**
     * @return list<string>
     */
    private static function timeline(Crawler $crawler): array
    {
        $steps = $crawler->filter('main ol > li')->each(static fn (Crawler $step): string => self::normalizedText($step->html()));
        self::assertNotSame([], $steps, 'The page must hold a timeline (an ol of li steps in main).');

        return $steps;
    }

    /**
     * @return list<int>
     */
    private static function currentIndexes(Crawler $crawler): array
    {
        $indexes = [];
        $crawler->filter('main ol > li')->each(static function (Crawler $step, int $index) use (&$indexes): void {
            if ('step' === $step->attr('aria-current') || $step->filter('[aria-current="step"]')->count() > 0) {
                $indexes[] = $index;
            }
        });

        return $indexes;
    }

    /**
     * True when the page text puts "retenu" next to the slot starting at $start.
     */
    private static function slotIsMarkedChosen(string $text, string $start): bool
    {
        return 1 === preg_match(\sprintf('/retenu.{0,80}%1$s|%1$s.{0,60}retenu/iu', preg_quote($start, '/')), $text);
    }
}
