<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Admin;

use App\Collector\CollectorReviewer;
use App\Entity\CollectorProfile;
use App\Entity\User;
use App\Enum\AdminAction;
use App\Enum\VehicleType;
use App\Factory\CollectorProfileFactory;
use App\Factory\UserFactory;
use App\Tests\Functional\CollectorReviewTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * Review of the collector applications by an administrator (spec 007). Form `collector_rejection`.
 */
final class CollectorControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CollectorReviewTestTrait;
    use Factories;

    private const string APPROVE = 'Valider la candidature';
    private const string REJECT = 'Refuser la candidature';
    private const string WITHDRAW = 'Retirer la validation';
    private const string SCRIPT = '<script>alert(1)</script><b>x</b>';

    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->admin = UserFactory::new()->admin()->create();
        $this->client->loginUser($this->admin);
    }

    #[TestDox('F2: the list shows pending profiles by default, oldest first, 10 per page')]
    public function testTheListShowsPendingApplicationsOldestFirst(): void
    {
        foreach ([7, 3, 11, 1, 9, 5, 2, 10, 4, 8, 6] as $day) {
            $this->listed($day);
        }
        self::approvedCollector($this->admin, ['user' => UserFactory::new(['lastName' => 'Valide'])]);
        CollectorProfileFactory::new()->rejected('Motif')->create(['user' => UserFactory::new(['lastName' => 'Refuse'])]);

        $first = $this->names($this->client->request('GET', '/admin/collectors'));
        $second = $this->names($this->client->request('GET', '/admin/collectors?page=2'));

        self::assertSame(array_map(static fn (int $n): string => \sprintf('Attente%02d', $n), range(1, 10)), $first);
        self::assertSame(['Attente11'], $second);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function filterProvider(): iterable
    {
        yield 'approved' => ['approved', 11, 'status=approved'];
        yield 'all' => ['', 12, 'status='];
    }

    #[DataProvider('filterProvider')]
    #[TestDox('F3: the list is filtered by status, and the link to page 2 keeps the filter')]
    public function testTheFilterIsKeptByThePagination(string $status, int $total, string $query): void
    {
        for ($i = 0; $i < 11; ++$i) {
            self::approvedCollector($this->admin);
        }
        self::candidate();

        $first = $this->client->request('GET', '/admin/collectors?status='.$status);
        $link = $first->filter('a[href*="page=2"]');
        self::assertGreaterThan(0, $link->count());
        self::assertStringContainsString($query, (string) $link->first()->attr('href'));
        $second = $this->client->click($link->first()->link());

        self::assertCount($total - 10, self::rowTexts($second));
    }

    #[TestDox('F3: a filter without result shows a message')]
    public function testAFilterWithoutResultShowsAMessage(): void
    {
        self::candidate();

        $this->client->request('GET', '/admin/collectors?status=rejected');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aucun');
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function showProvider(): iterable
    {
        yield 'pending' => ['pending', ['En attente'], [self::APPROVE, self::REJECT]];
        yield 'approved' => ['approved', ['Validé', '03/12/2026', 'Alice Valideuse'], [self::WITHDRAW]];
        yield 'rejected' => ['rejected', ['Refusé', 'SIRET introuvable'], []];
    }

    /**
     * @param list<string> $texts
     * @param list<string> $actions
     */
    #[DataProvider('showProvider')]
    #[TestDox('F4: the profile page shows the application, the payout account and only the possible decisions')]
    public function testTheProfilePageShowsTheApplication(string $status, array $texts, array $actions): void
    {
        $attributes = [
            'user' => UserFactory::new(['firstName' => 'Nadia', 'lastName' => 'Petit', 'email' => 'nadia.petit@example.com']),
            'siret' => '73282932000074', 'postalCode' => '69002', 'city' => 'Lyon', 'radiusKm' => 20,
            'vehicleType' => VehicleType::Van, 'appliedAt' => new \DateTimeImmutable('2026-11-23 09:00:00'),
        ];
        $profile = match ($status) {
            'approved' => self::approvedCollector(UserFactory::new()->admin()->create(['firstName' => 'Alice', 'lastName' => 'Valideuse']), $attributes),
            'rejected' => CollectorProfileFactory::new()->readyForPayouts()->rejected('SIRET introuvable')->create($attributes),
            default => self::candidate(true, $attributes),
        };

        $crawler = $this->client->request('GET', '/admin/collectors/'.$profile->getId());

        self::assertResponseIsSuccessful();
        foreach (['Nadia', 'Petit', 'nadia.petit@example.com', '69002', 'Lyon', '20 km', 'Utilitaire', '23/11/2026', 'Prêt', ...$texts] as $expected) {
            self::assertSelectorTextContains('main', $expected);
        }
        self::assertStringContainsString('73282932000074', (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $crawler->filter('main')->text()));
        foreach ([self::APPROVE, self::REJECT, self::WITHDRAW] as $label) {
            $found = $crawler->filter('main a, main button')->reduce(static fn (Crawler $node): bool => str_contains($node->text(), $label));
            self::assertSame(\in_array($label, $actions, true), $found->count() > 0, $label);
        }
    }

    #[TestDox('F5: approving records the status, date and author, grants ROLE_COLLECTOR and redirects with a message')]
    public function testApprovingValidatesTheCandidate(): void
    {
        self::mockTime('2027-01-04 10:00:00');
        $id = self::candidate()->getId();

        $this->approve($id);

        self::assertResponseRedirects('/admin/collectors/'.$id, Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="status"]');
        self::assertSame([
            'status' => 'approved',
            'validatedAt' => '2027-01-04 10:00:00',
            'validatedBy' => $this->admin->getId(),
            'reason' => null,
            'roles' => ['ROLE_COLLECTOR', 'ROLE_USER'],
        ], self::reviewState($id));
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function notReadyProvider(): iterable
    {
        yield 'account to create' => [null, 'À créer'];
        yield 'account to complete' => ['acct_test_incomplete', 'À compléter'];
    }

    #[DataProvider('notReadyProvider')]
    #[TestDox('F6: without a ready payout account there is an explanation and no approval button')]
    public function testAnAccountNotReadyHasNoApprovalButton(?string $accountId, string $label): void
    {
        $id = self::candidate(false, ['paymentAccountId' => $accountId])->getId();

        $crawler = $this->client->request('GET', '/admin/collectors/'.$id);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $label);
        self::assertSelectorTextContains('main', 'compte de paiement');
        self::assertCount(0, $crawler->selectButton(self::APPROVE));
    }

    #[DataProvider('notReadyProvider')]
    #[TestDox('F6: an approval sent anyway shows a message and changes nothing')]
    public function testAnApprovalOfAnAccountNotReadyChangesNothing(?string $accountId, string $label): void
    {
        $token = $this->approvalToken(self::candidate()->getId());
        $id = self::candidate(false, ['paymentAccountId' => $accountId])->getId();
        $before = self::reviewState($id);

        $this->client->request('POST', \sprintf('/admin/collectors/%d/approve', $id), ['_token' => $token]);

        self::assertResponseRedirects('/admin/collectors/'.$id, Response::HTTP_SEE_OTHER);
        self::assertQueuedEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorExists('[role="alert"]');
        self::assertSelectorTextContains('main', $label);
        self::assertSame($before, self::reviewState($id));
        self::assertCount(0, self::adminLogs());
    }

    #[TestDox('F7: rejecting records the status and the reason, even without a ready account')]
    public function testRejectingRecordsTheReason(): void
    {
        $id = self::candidate(false)->getId();

        $this->decide('reject', $id, 'Véhicule non précisé');

        self::assertResponseRedirects('/admin/collectors/'.$id, Response::HTTP_SEE_OTHER);
        $state = self::reviewState($id);
        self::assertSame(['rejected', 'Véhicule non précisé'], [$state['status'], $state['reason']]);
    }

    #[TestDox('F7: withdrawing erases the validation and removes ROLE_COLLECTOR')]
    public function testWithdrawingRemovesTheCollectorAccess(): void
    {
        $id = self::approvedCollector($this->admin)->getId();

        $this->decide('withdraw', $id, 'Assurance expirée');

        self::assertResponseRedirects('/admin/collectors/'.$id, Response::HTTP_SEE_OTHER);
        self::assertSame([
            'status' => 'rejected', 'validatedAt' => null, 'validatedBy' => null,
            'reason' => 'Assurance expirée', 'roles' => ['ROLE_USER'],
        ], self::reviewState($id));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidReasonProvider(): iterable
    {
        foreach (['reject', 'withdraw'] as $decision) {
            yield $decision.' with an empty reason' => [$decision, ''];
            yield $decision.' with spaces only' => [$decision, '   '];
            yield $decision.' with 1001 characters' => [$decision, str_repeat('a', 1001)];
        }
    }

    #[DataProvider('invalidReasonProvider')]
    #[TestDox('F8: an empty or too long reason gives 422 on the field and changes nothing')]
    public function testAnInvalidReasonIsRefused(string $decision, string $reason): void
    {
        $id = $this->profileFor($decision);
        $before = self::reviewState($id);

        $this->decide($decision, $id, $reason);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#collector_rejection_reason_error');
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::reviewState($id));
        self::assertCount(0, self::adminLogs());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reasonDecisionProvider(): iterable
    {
        yield 'reject' => ['reject'];
        yield 'withdraw' => ['withdraw'];
    }

    #[DataProvider('reasonDecisionProvider')]
    #[TestDox('F8: a reason of 1000 characters is accepted')]
    public function testAReasonOfAThousandCharactersIsAccepted(string $decision): void
    {
        $id = $this->profileFor($decision);

        $this->decide($decision, $id, str_repeat('a', 1000));

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(str_repeat('a', 1000), self::reviewState($id)['reason']);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function csrfProvider(): iterable
    {
        foreach (['approve', 'reject', 'withdraw'] as $decision) {
            yield $decision.' without token' => [$decision, null];
            yield $decision.' with a wrong token' => [$decision, 'wrong'];
        }
    }

    #[DataProvider('csrfProvider')]
    #[TestDox('F9: without a valid CSRF token a decision changes nothing, neither log nor email')]
    public function testADecisionNeedsAValidCsrfToken(string $decision, ?string $token): void
    {
        $id = $this->profileFor($decision);
        $before = self::reviewState($id);
        $this->client->request('GET', '/admin/collectors/'.$id);
        self::assertResponseIsSuccessful();
        $data = null === $token ? [] : ['_token' => $token];

        $this->client->request('POST', \sprintf('/admin/collectors/%d/%s', $id, $decision), 'approve' === $decision ? $data : ['collector_rejection' => $data + ['reason' => 'Motif']]);

        self::assertResponseStatusCodeSame('approve' === $decision ? Response::HTTP_FORBIDDEN : Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertQueuedEmailCount(0);
        self::assertSame($before, self::reviewState($id));
        self::assertCount(0, self::adminLogs());
    }

    #[TestDox('F9: the approval cannot be a GET')]
    public function testApprovingWithGetIsNotAllowed(): void
    {
        $id = self::candidate()->getId();

        $this->client->request('GET', \sprintf('/admin/collectors/%d/approve', $id));

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    /**
     * @return iterable<string, array{string, string, string, string, ?string}>
     */
    public static function decisionProvider(): iterable
    {
        yield 'approval' => ['approve', 'approved', 'pending', 'approved', null];
        yield 'refusal' => ['reject', 'rejected', 'pending', 'rejected', 'Justificatif illisible'];
        yield 'withdrawal' => ['withdraw', 'withdrawn', 'approved', 'rejected', 'Justificatif illisible'];
    }

    #[DataProvider('decisionProvider')]
    #[TestDox('F10: each decision writes a single log entry: who, what, which profile, when, statuses and reason')]
    public function testADecisionIsLoggedOnce(string $decision, string $action, string $from, string $to, ?string $reason): void
    {
        $now = self::mockTime('2027-01-04 10:00:00')->now();
        $id = $this->profileFor($decision);

        $this->perform($decision, $id, $reason);

        $logs = self::adminLogs();
        self::assertCount(1, $logs);
        self::assertSame(AdminAction::from($action), $logs[0]->getAction());
        self::assertSame([$this->admin->getId(), 'CollectorProfile', $id], [$logs[0]->getAdmin()->getId(), $logs[0]->getSubjectType(), $logs[0]->getSubjectId()]);
        self::assertEquals($now, $logs[0]->getOccurredAt());
        self::assertSame(['old' => $from, 'new' => $to], $logs[0]->getChanges()['status'] ?? null);
        if (null !== $reason) {
            self::assertStringContainsString($reason, json_encode($logs[0]->getChanges(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        }
    }

    #[DataProvider('decisionProvider')]
    #[TestDox('F11: each decision sends one email to the candidate, with the reason or the reconnection notice')]
    public function testADecisionEmailsTheCandidate(string $decision, string $action, string $from, string $to, ?string $reason): void
    {
        $id = $this->profileFor($decision, ['user' => UserFactory::new(['email' => 'candidate@example.com', 'roles' => 'withdraw' === $decision ? ['ROLE_COLLECTOR'] : []])]);

        $this->perform($decision, $id, $reason);

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(['candidate@example.com'], array_map(static fn ($address): string => $address->getAddress(), [...$email->getTo(), ...$email->getCc(), ...$email->getBcc()]));
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('/collector/profile', $body);
            self::assertStringContainsString($reason ?? 'reconn', $body);
        }
    }

    /**
     * @return iterable<string, array{?string, string, string, int}>
     */
    public static function impossibleProvider(): iterable
    {
        yield 'approval sent twice' => ['approve', 'pending', 'approve', 1];
        yield 'refusal sent twice' => ['reject', 'pending', 'reject', 1];
        yield 'withdrawal sent twice' => ['withdraw', 'approved', 'withdraw', 1];
        yield 'approval of a rejected profile' => [null, 'rejected', 'approve', 0];
        yield 'refusal of a rejected profile' => [null, 'rejected', 'reject', 0];
        yield 'withdrawal of a pending profile' => [null, 'pending', 'withdraw', 0];
    }

    #[DataProvider('impossibleProvider')]
    #[TestDox('F12: an impossible decision says « déjà traitée », without a second email or log entry')]
    public function testAnImpossibleDecisionIsAlreadyProcessed(?string $first, string $status, string $decision, int $logCount): void
    {
        $approvalToken = $this->approvalToken(self::candidate()->getId());
        $id = match ($status) {
            'approved' => self::approvedCollector($this->admin)->getId(),
            'rejected' => CollectorProfileFactory::new()->readyForPayouts()->rejected('Motif')->create()->getId(),
            default => self::candidate()->getId(),
        };
        $data = 'approve' === $decision
            ? ['_token' => $approvalToken]
            : ['collector_rejection' => ['reason' => 'Second motif', '_token' => $this->rejectionToken(self::candidate()->getId())]];
        $url = \sprintf('/admin/collectors/%d/%s', $id, $decision);
        if (null !== $first) {
            $this->client->request('POST', $url, $data);
            self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        }
        $before = self::reviewState($id);

        $this->client->request('POST', $url, $data);

        self::assertResponseRedirects('/admin/collectors/'.$id, Response::HTTP_SEE_OTHER);
        // The test client keeps the emails of the previous requests: only the first decision's one is expected.
        self::assertQueuedEmailCount($logCount);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'déjà traité');
        self::assertSame($before, self::reviewState($id));
        self::assertCount($logCount, self::adminLogs());
    }

    #[TestDox('F14: a logged-in collector loses ROLE_COLLECTOR at the next request after a withdrawal')]
    public function testAWithdrawalTakesEffectAtTheNextRequest(): void
    {
        $profile = self::approvedCollector($this->admin);
        $id = $profile->getId();
        $this->client->loginUser($profile->getUser());
        self::assertContains('ROLE_COLLECTOR', $this->rolesOfNextRequest($this->client));
        $adminId = $this->admin->getId();
        $fresh = self::reload(CollectorProfile::class, $id);
        $admin = self::entityManager()->find(User::class, $adminId);
        self::assertInstanceOf(CollectorProfile::class, $fresh);
        self::assertNotNull($admin);

        static::getContainer()->get(CollectorReviewer::class)->withdraw($fresh, $admin, 'Motif');

        self::assertNotContains('ROLE_COLLECTOR', $this->rolesOfNextRequest($this->client));
    }

    #[TestDox('F15: a collector who is also an administrator keeps ROLE_ADMIN and the administration')]
    public function testAWithdrawalKeepsTheAdministratorRole(): void
    {
        $both = UserFactory::createOne(['roles' => ['ROLE_ADMIN', 'ROLE_COLLECTOR']]);
        $id = self::approvedCollector($this->admin, ['user' => $both])->getId();

        $this->decide('withdraw', $id, 'Motif');

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], self::reviewState($id)['roles']);
        $reloaded = self::reload(User::class, $both->getId());
        self::assertInstanceOf(User::class, $reloaded);
        $this->client->loginUser($reloaded);
        $this->client->request('GET', '/admin/collectors');
        self::assertResponseIsSuccessful();
    }

    #[TestDox('F16: the reason is escaped on the admin page, the candidate profile and the HTML email, raw in the text email')]
    public function testTheReasonIsNeverInterpreted(): void
    {
        $profile = self::candidate();
        $id = $profile->getId();
        $candidate = $profile->getUser();

        $this->decide('reject', $id, self::SCRIPT);

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString(self::SCRIPT, (string) $email->getTextBody());
        $pages = [(string) $email->getHtmlBody()];
        $this->client->request('GET', '/admin/collectors/'.$id);
        $pages[] = (string) $this->client->getResponse()->getContent();
        $this->client->loginUser($candidate);
        $this->client->request('GET', '/collector/profile');
        $pages[] = (string) $this->client->getResponse()->getContent();
        foreach ($pages as $html) {
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
            self::assertStringNotContainsString('<script>alert(1)', $html);
            self::assertStringNotContainsString('<b>x</b>', $html);
        }
    }

    /** A pending candidate applied on the given day of November, listed under « Attente{day} ». */
    private function listed(int $day): void
    {
        self::candidate(false, [
            'user' => UserFactory::new(['firstName' => 'Zoé', 'lastName' => \sprintf('Attente%02d', $day)]),
            'appliedAt' => new \DateTimeImmutable(\sprintf('2026-11-%02d 09:00:00', $day)),
        ]);
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return array_map(
            static fn (string $row): string => 1 === preg_match('/(Attente|Valide|Refuse)(\d\d)?/', $row, $matches) ? $matches[0] : $row,
            self::rowTexts($crawler),
        );
    }

    /**
     * A profile on which the decision is possible.
     *
     * @param array<string, mixed> $attributes
     */
    private function profileFor(string $decision, array $attributes = []): ?int
    {
        return 'withdraw' === $decision
            ? self::approvedCollector($this->admin, $attributes)->getId()
            : self::candidate(true, $attributes)->getId();
    }

    private function approve(?int $id): void
    {
        $crawler = $this->client->request('GET', '/admin/collectors/'.$id);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton(self::APPROVE)->form());
    }

    private function decide(string $decision, ?int $id, string $reason): void
    {
        self::submitForm($this->client, 'collector_rejection', \sprintf('/admin/collectors/%d/%s', $id, $decision), ['reason' => $reason]);
    }

    private function perform(string $decision, ?int $id, ?string $reason): void
    {
        null === $reason ? $this->approve($id) : $this->decide($decision, $id, $reason);
        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
    }

    private function approvalToken(?int $readyProfileId): string
    {
        $crawler = $this->client->request('GET', '/admin/collectors/'.$readyProfileId);
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('form[action$="/approve"] input[name="_token"]')->attr('value');
    }

    private function rejectionToken(?int $pendingProfileId): string
    {
        $crawler = $this->client->request('GET', \sprintf('/admin/collectors/%d/reject', $pendingProfileId));
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('input[name="collector_rejection[_token]"]')->attr('value');
    }

    /**
     * @return array<mixed>
     */
    private function rolesOfNextRequest(KernelBrowser $client): array
    {
        $client->enableProfiler();
        $client->request('GET', '/');
        $profile = $client->getProfile();
        self::assertNotFalse($profile);
        self::assertNotNull($profile);
        /** @var \Symfony\Bundle\SecurityBundle\DataCollector\SecurityDataCollector $security */
        $security = $profile->getCollector('security');
        $roles = $security->getRoles();

        return \is_array($roles) ? $roles : (array) $roles->getValue(true);
    }
}
