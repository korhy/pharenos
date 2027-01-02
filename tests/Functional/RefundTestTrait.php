<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Payment;
use App\Entity\PickupRequest;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\Factory\UserFactory;
use App\Message\RefundPayment;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * Data builders and assertions shared by the cancellation and refund tests (spec 008).
 */
trait RefundTestTrait
{
    use PickupRequestTestTrait;

    private const string REASON = 'Je garde finalement mes appareils';

    /**
     * A published request of $requester with the reference PH-AAAAAAAA and its paid payment (5 500 c).
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function paidRequest(?User $requester = null, array $attributes = []): PickupRequest
    {
        ['laptop' => $laptop, 'screen' => $screen] = self::createCategories();

        return self::publishedRequest($requester ?? UserFactory::createOne(), $laptop, $screen, $attributes + ['reference' => 'PH-AAAAAAAA']);
    }

    /**
     * An accepted request of $requester, held by $collector.
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function acceptedRequest(User $requester, User $collector, array $attributes = []): PickupRequest
    {
        return self::paidRequest($requester, $attributes + [
            'status' => PickupStatus::Accepted,
            'collector' => $collector,
            'acceptedAt' => self::frozenNow(),
        ]);
    }

    /**
     * A cancelled request whose refund was asked for and not yet sent to Stripe.
     *
     * @param array<string, mixed> $attributes overrides of the request attributes
     */
    private static function refundPendingRequest(?User $requester = null, array $attributes = []): PickupRequest
    {
        $request = self::paidRequest($requester, $attributes + [
            'status' => PickupStatus::Cancelled,
            'cancelReason' => self::REASON,
            'cancelledAt' => self::frozenNow(),
        ]);
        $id = (int) $request->getId();
        self::paymentOf($id)->requestRefund(self::frozenNow());
        self::entityManager()->flush();
        self::entityManager()->clear();

        return self::reloadRequest($id);
    }

    private static function paymentOf(?int $requestId): Payment
    {
        self::entityManager()->clear();
        $payment = self::entityManager()->getRepository(Payment::class)->findOneBy(['pickupRequest' => $requestId]);
        self::assertNotNull($payment);

        return $payment;
    }

    /**
     * The stored request, payment and history, read in the database (works with a closed entity manager).
     *
     * @return array<string, mixed>
     */
    private static function snapshot(?int $requestId): array
    {
        $connection = self::entityManager()->getConnection();

        return [
            'request' => $connection->fetchAssociative('SELECT * FROM pickup_request WHERE id = ?', [$requestId]),
            'payment' => $connection->fetchAssociative('SELECT * FROM payment WHERE pickup_request_id = ?', [$requestId]),
            'history' => $connection->fetchAllAssociative('SELECT * FROM status_history WHERE pickup_request_id = ? ORDER BY id', [$requestId]),
        ];
    }

    /**
     * The refunds queued on `async`. A new HTTP request empties the transport: read it right after the request.
     *
     * @return list<RefundPayment>
     */
    private static function queuedRefunds(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $messages = array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $transport->getSent());

        return array_values(array_filter($messages, static fn (object $message): bool => $message instanceof RefundPayment));
    }

    /**
     * Every email queued during the test.
     *
     * @return list<Email>
     */
    private static function emails(): array
    {
        return array_values(array_filter(self::getMailerMessages(), static fn (object $message): bool => $message instanceof Email));
    }

    /**
     * @return list<string>
     */
    private static function recipients(Email $email): array
    {
        return array_values(array_map(static fn ($address): string => $address->getAddress(), $email->getTo()));
    }

    private static function supportEmail(): string
    {
        $email = static::getContainer()->getParameter('app.support_email');
        self::assertIsString($email);

        return $email;
    }

    /**
     * Subject, HTML and text of an email, with folded spaces.
     */
    private static function wholeEmail(Email $email): string
    {
        return implode("\n", [
            (string) $email->getSubject(),
            self::normalizedText((string) $email->getHtmlBody()),
            self::normalizedText((string) $email->getTextBody()),
        ]);
    }

    /**
     * Records what the application logs from now on.
     */
    private static function recordLogs(): TestHandler
    {
        $logger = static::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $handler->setSkipReset(true);
        $logger->pushHandler($handler);

        return $handler;
    }
}
