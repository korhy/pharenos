<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DeviceCategory;
use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Entity\User;
use App\Enum\ItemCondition;
use App\Enum\PaymentStatus;
use App\Enum\PickupStatus;
use App\Factory\AvailabilitySlotFactory;
use App\Factory\DeviceCategoryFactory;
use App\Factory\PaymentFactory;
use App\Factory\PickupItemFactory;
use App\Factory\PickupRequestFactory;
use App\Payment\InMemoryPaymentGateway;
use App\Payment\PaymentGatewayInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Mime\Email;

/**
 * Data builders and request helpers shared by the pickup-request functional tests (spec 002).
 * Factory attributes use the entity property names; coordinates are DECIMAL(10,7) strings.
 */
trait PickupRequestTestTrait
{
    use AdminTestTrait;

    private const string WEBHOOK_SECRET = 'whsec_test_pharenos';
    private const string STREET = '5 rue Victor Hugo';

    /** Frozen « now » of the plan: 2027-01-04 10:00 (Europe/Paris). */
    private static function frozenNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2027-01-04 10:00:00', new \DateTimeZone('Europe/Paris'));
    }

    /**
     * @return array{laptop: DeviceCategory, screen: DeviceCategory}
     */
    private static function createCategories(): array
    {
        return [
            'laptop' => DeviceCategoryFactory::createOne(['name' => 'Ordinateur portable', 'priceCents' => 1250]),
            'screen' => DeviceCategoryFactory::createOne(['name' => 'Écran', 'priceCents' => 3000]),
        ];
    }

    /**
     * Step 1 only: one item, no address, no slot.
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function stepOneDraft(User $user, DeviceCategory $category, array $attributes = []): PickupRequest
    {
        $request = PickupRequestFactory::createOne($attributes + [
            'requester' => $user,
            'status' => PickupStatus::Draft,
            'street' => null,
            'postalCode' => null,
            'city' => null,
            'latitude' => null,
            'longitude' => null,
            'accessInfo' => null,
            'contactPhone' => null,
            'comment' => null,
            'reference' => null,
            'publishedAt' => null,
        ]);
        PickupItemFactory::createOne([
            'pickupRequest' => $request, 'deviceCategory' => $category, 'label' => 'Vieux portable',
            'quantity' => 1, 'condition' => ItemCondition::Working, 'unitPriceCents' => null,
        ]);

        return $request;
    }

    /**
     * The reference draft: 2 x laptop + 1 x screen (5 500 c), located in Lyon (coordinates A),
     * two slots on 2027-01-10. With $frozen, the unit prices are already frozen (payment launched).
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function completeDraft(User $user, DeviceCategory $laptop, DeviceCategory $screen, bool $frozen = false, array $attributes = []): PickupRequest
    {
        $request = PickupRequestFactory::createOne($attributes + [
            'requester' => $user,
            'status' => PickupStatus::Draft,
            'street' => self::STREET,
            'postalCode' => '69002',
            'city' => 'Lyon',
            'latitude' => '45.7640000',
            'longitude' => '4.8357000',
            'accessInfo' => 'Code 1234',
            'contactPhone' => '0612345678',
            'comment' => 'Au troisième étage',
            'reference' => null,
            'publishedAt' => null,
        ]);
        PickupItemFactory::createOne([
            'pickupRequest' => $request, 'deviceCategory' => $laptop, 'label' => 'Portable de bureau',
            'quantity' => 2, 'condition' => ItemCondition::Working, 'unitPriceCents' => $frozen ? 1250 : null,
        ]);
        PickupItemFactory::createOne([
            'pickupRequest' => $request, 'deviceCategory' => $screen, 'label' => 'Écran 24 pouces',
            'quantity' => 1, 'condition' => ItemCondition::OutOfOrder, 'unitPriceCents' => $frozen ? 3000 : null,
        ]);
        foreach ([['09:00', '12:00'], ['14:00', '18:00']] as [$start, $end]) {
            AvailabilitySlotFactory::createOne([
                'pickupRequest' => $request,
                'startAt' => new \DateTimeImmutable('2027-01-10 '.$start, new \DateTimeZone('Europe/Paris')),
                'endAt' => new \DateTimeImmutable('2027-01-10 '.$end, new \DateTimeZone('Europe/Paris')),
                'isSelected' => false,
            ]);
        }

        return $request;
    }

    /**
     * A draft whose payment was launched (frozen prices, pending payment for the reference amounts).
     */
    private static function launchedDraft(User $user, DeviceCategory $laptop, DeviceCategory $screen, string $sessionId = 'cs_test_current'): PickupRequest
    {
        $request = self::completeDraft($user, $laptop, $screen, true);
        PaymentFactory::createOne([
            'pickupRequest' => $request, 'amountCents' => 5500, 'platformFeeCents' => 1100,
            'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Pending,
            'checkoutSessionId' => $sessionId, 'paymentIntentId' => null, 'paidAt' => null,
        ]);

        return $request;
    }

    /**
     * A published request: the reference draft with frozen prices, a `PH-` reference, a publication
     * date and a paid payment (5 500 / 1 100 / 4 400). The status is set by the factory: no transition.
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function publishedRequest(User $user, DeviceCategory $laptop, DeviceCategory $screen, array $attributes = []): PickupRequest
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $code = '';
        for ($i = 0; $i < 8; ++$i) {
            $code .= $alphabet[random_int(0, 31)];
        }
        $request = self::completeDraft($user, $laptop, $screen, true, $attributes + [
            'status' => PickupStatus::Published,
            'reference' => 'PH-'.$code,
            'publishedAt' => self::frozenNow(),
        ]);
        PaymentFactory::createOne([
            'pickupRequest' => $request, 'amountCents' => 5500, 'platformFeeCents' => 1100,
            'collectorAmountCents' => 4400, 'currency' => 'EUR', 'status' => PaymentStatus::Paid,
            'checkoutSessionId' => 'cs_test_'.strtolower($code), 'paymentIntentId' => 'pi_test_'.strtolower($code),
            'paidAt' => self::frozenNow(),
        ]);

        return $request;
    }

    /**
     * Persists a dated status_history row ($at is a Europe/Paris wall-clock time).
     */
    private static function historyRow(PickupRequest $request, ?PickupStatus $from, PickupStatus $to, string $at): StatusHistory
    {
        $row = new StatusHistory($request, null, $from, $to, new \DateTimeImmutable($at, new \DateTimeZone('Europe/Paris')));
        $em = self::entityManager();
        $em->persist($row);
        $em->flush();

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private static function itemRow(int $categoryId, string $label = 'Vieux portable', string|int $quantity = 1, string $condition = 'working'): array
    {
        return ['category' => (string) $categoryId, 'label' => $label, 'quantity' => (string) $quantity, 'condition' => $condition];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function locationData(array $overrides = []): array
    {
        return $overrides + [
            'street' => '10 rue de la Paix',
            'postalCode' => '75002',
            'city' => 'Paris',
            'accessInfo' => 'Code 1234, 3e étage',
            'contactPhone' => '0612345678',
            'comment' => 'Merci de sonner deux fois',
            'slots' => [
                ['date' => '2027-01-10', 'startTime' => '09:00', 'endTime' => '12:00'],
                ['date' => '2027-01-10', 'startTime' => '14:00', 'endTime' => '18:00'],
            ],
        ];
    }

    /**
     * What a step must leave untouched when it is refused.
     *
     * @return array<string, mixed>
     */
    private static function draftState(?int $id): array
    {
        $request = self::reloadRequest($id);

        $items = [];
        foreach ($request->getItems() as $item) {
            $items[] = [$item->getDeviceCategory()->getName(), $item->getLabel(), $item->getQuantity(), $item->getCondition()->value, $item->getUnitPriceCents()];
        }
        sort($items);
        $slots = [];
        foreach ($request->getAvailabilitySlots() as $slot) {
            $slots[] = $slot->getStartAt()->format('Y-m-d H:i').'/'.$slot->getEndAt()->format('Y-m-d H:i');
        }
        sort($slots);

        return [
            'status' => $request->getStatus()->value,
            'street' => $request->getStreet(),
            'postalCode' => $request->getPostalCode(),
            'city' => $request->getCity(),
            'latitude' => null === $request->getLatitude() ? null : (float) $request->getLatitude(),
            'longitude' => null === $request->getLongitude() ? null : (float) $request->getLongitude(),
            'accessInfo' => $request->getAccessInfo(),
            'contactPhone' => $request->getContactPhone(),
            'comment' => $request->getComment(),
            'items' => $items,
            'slots' => $slots,
        ];
    }

    private static function reloadRequest(?int $id): PickupRequest
    {
        $request = self::reload(PickupRequest::class, $id);
        self::assertInstanceOf(PickupRequest::class, $request);

        return $request;
    }

    private static function reloadCategory(?int $id): DeviceCategory
    {
        $category = self::reload(DeviceCategory::class, $id);
        self::assertInstanceOf(DeviceCategory::class, $category);

        return $category;
    }

    private static function idOf(DeviceCategory $category): int
    {
        $id = $category->getId();
        self::assertNotNull($id);

        return $id;
    }

    /**
     * HTML body of the only queued email, as plain text with folded spaces.
     */
    private static function queuedEmailText(): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return self::normalizedText((string) $email->getHtmlBody());
    }

    private static function gateway(): InMemoryPaymentGateway
    {
        $gateway = static::getContainer()->get(PaymentGatewayInterface::class);
        self::assertInstanceOf(InMemoryPaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * Page text with every kind of space (NBSP, narrow NBSP) folded into one plain space.
     */
    private static function normalizedText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5);

        return trim((string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text));
    }

    private static function pageText(KernelBrowser $client): string
    {
        return self::normalizedText((string) $client->getResponse()->getContent());
    }

    /**
     * Reads the CSRF token of a form on a page (the token depends on the form name and the session only).
     */
    private static function csrfToken(KernelBrowser $client, string $pageUrl, string $formName): string
    {
        $crawler = $client->request('GET', $pageUrl);
        self::assertTrue($client->getResponse()->isSuccessful(), \sprintf('%s must open to read a token.', $pageUrl));

        return (string) $crawler->filter(\sprintf('input[name="%s[_token]"]', $formName))->attr('value');
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function postForm(KernelBrowser $client, string $url, string $formName, array $data, string $token): void
    {
        $client->request('POST', $url, [$formName => $data + ['_token' => $token]]);
    }

    // ---------------------------------------------------------------- Stripe webhook

    private static function eventPayload(string $eventId, string $sessionId, string $type = 'checkout.session.completed', string $paymentStatus = 'paid', string $paymentIntent = 'pi_test_1'): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => [
                'id' => $sessionId,
                'object' => 'checkout.session',
                'payment_status' => $paymentStatus,
                'payment_intent' => $paymentIntent,
            ]],
        ], \JSON_THROW_ON_ERROR);
    }

    private static function signatureHeader(string $payload, ?int $timestamp = null, string $secret = self::WEBHOOK_SECRET): string
    {
        $timestamp ??= time();

        return \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $secret));
    }

    /**
     * Posts the raw payload; $signature null sends no Stripe-Signature header.
     */
    private static function postWebhook(KernelBrowser $client, string $payload, ?string $signature): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $signature) {
            $server['HTTP_STRIPE_SIGNATURE'] = $signature;
        }
        $client->request('POST', '/webhook/stripe', [], [], $server, $payload);
    }

    private static function postSignedEvent(KernelBrowser $client, string $eventId, string $sessionId, string $type = 'checkout.session.completed', string $paymentStatus = 'paid', string $paymentIntent = 'pi_test_1'): void
    {
        $payload = self::eventPayload($eventId, $sessionId, $type, $paymentStatus, $paymentIntent);
        self::postWebhook($client, $payload, self::signatureHeader($payload));
    }
}
