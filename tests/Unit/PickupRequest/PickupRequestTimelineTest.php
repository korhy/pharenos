<?php

declare(strict_types=1);

namespace App\Tests\Unit\PickupRequest;

use App\Entity\PickupRequest;
use App\Entity\StatusHistory;
use App\Entity\User;
use App\Enum\PickupStatus;
use App\PickupRequest\PickupRequestTimeline;
use App\PickupRequest\TimelineStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The timeline is a pure function of the current status and the chronological status history.
 * T1 < T2 < T3 < T4 < T5 are 2027-01-05 to 2027-01-09, 10:00 (Europe/Paris).
 * Each step is summarised as "status:state:date" (date "-" when the step has no date).
 */
final class PickupRequestTimelineTest extends TestCase
{
    private PickupRequest $request;

    protected function setUp(): void
    {
        $now = new \DateTimeImmutable('2027-01-04 10:00:00', new \DateTimeZone('Europe/Paris'));
        $this->request = new PickupRequest(new User($now), $now);
    }

    #[TestDox('U1: a published request has Published current and dated, the four next steps upcoming without date')]
    public function testPublishedRequest(): void
    {
        $history = [$this->row(PickupStatus::Draft, PickupStatus::Published, 1)];

        self::assertSame([
            'published:current:T1',
            'accepted:upcoming:-',
            'collected:upcoming:-',
            'deposited:upcoming:-',
            'closed:upcoming:-',
        ], $this->summary(PickupStatus::Published, $history));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('nominalStatuses')]
    #[TestDox('U2: the steps before the current status are done, the current one is current, the next ones upcoming')]
    public function testNominalProgress(PickupStatus $current, array $expected): void
    {
        $history = $this->nominalHistory(4);

        self::assertSame($expected, $this->summary($current, $history));
    }

    /**
     * @return iterable<string, array{PickupStatus, list<string>}>
     */
    public static function nominalStatuses(): iterable
    {
        yield 'accepted' => [PickupStatus::Accepted, [
            'published:done:T1', 'accepted:current:T2', 'collected:upcoming:-', 'deposited:upcoming:-', 'closed:upcoming:-',
        ]];
        yield 'collected' => [PickupStatus::Collected, [
            'published:done:T1', 'accepted:done:T2', 'collected:current:T3', 'deposited:upcoming:-', 'closed:upcoming:-',
        ]];
        yield 'deposited' => [PickupStatus::Deposited, [
            'published:done:T1', 'accepted:done:T2', 'collected:done:T3', 'deposited:current:T4', 'closed:upcoming:-',
        ]];
    }

    #[TestDox('U3: a closed request has the four previous steps done and Closed current, nothing upcoming')]
    public function testClosedRequest(): void
    {
        self::assertSame([
            'published:done:T1', 'accepted:done:T2', 'collected:done:T3', 'deposited:done:T4', 'closed:current:T5',
        ], $this->summary(PickupStatus::Closed, $this->nominalHistory(5)));
    }

    #[TestDox('U4: the date of a step is the last history entry towards its status')]
    public function testLastEntryIsKept(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Accepted, 2),
            $this->row(PickupStatus::Accepted, PickupStatus::Published, 3),
            $this->row(PickupStatus::Published, PickupStatus::Accepted, 4),
        ];

        self::assertSame([
            'published:done:T3', 'accepted:current:T4', 'collected:upcoming:-', 'deposited:upcoming:-', 'closed:upcoming:-',
        ], $this->summary(PickupStatus::Accepted, $history));
    }

    #[TestDox('U5: after a withdrawal the request is back to Published, dated of the return, Accepted upcoming without date')]
    public function testWithdrawal(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Accepted, 2),
            $this->row(PickupStatus::Accepted, PickupStatus::Published, 3),
        ];

        self::assertSame([
            'published:current:T3', 'accepted:upcoming:-', 'collected:upcoming:-', 'deposited:upcoming:-', 'closed:upcoming:-',
        ], $this->summary(PickupStatus::Published, $history));
    }

    #[TestDox('U6: cancelled from Published has exactly two steps, Published done and Cancelled current')]
    public function testCancelledFromPublished(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Cancelled, 2),
        ];

        self::assertSame(['published:done:T1', 'cancelled:current:T2'], $this->summary(PickupStatus::Cancelled, $history));
    }

    #[TestDox('U7: cancelled from Accepted has three steps')]
    public function testCancelledFromAccepted(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Accepted, 2),
            $this->row(PickupStatus::Accepted, PickupStatus::Cancelled, 3),
        ];

        self::assertSame(
            ['published:done:T1', 'accepted:done:T2', 'cancelled:current:T3'],
            $this->summary(PickupStatus::Cancelled, $history),
        );
    }

    #[TestDox('U8: an expired request has Published done and Expired current')]
    public function testExpired(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Expired, 2),
        ];

        self::assertSame(['published:done:T1', 'expired:current:T2'], $this->summary(PickupStatus::Expired, $history));
    }

    #[TestDox('U9: cancelled after a withdrawal follows the current path, Accepted does not appear')]
    public function testCancelledAfterWithdrawal(): void
    {
        $history = [
            $this->row(PickupStatus::Draft, PickupStatus::Published, 1),
            $this->row(PickupStatus::Published, PickupStatus::Accepted, 2),
            $this->row(PickupStatus::Accepted, PickupStatus::Published, 3),
            $this->row(PickupStatus::Published, PickupStatus::Cancelled, 4),
        ];

        self::assertSame(['published:done:T3', 'cancelled:current:T4'], $this->summary(PickupStatus::Cancelled, $history));
    }

    #[TestDox('U10: an incomplete history raises nothing and leaves the reached date empty')]
    public function testIncompleteHistory(): void
    {
        $history = [$this->row(PickupStatus::Draft, PickupStatus::Published, 1)];

        self::assertSame([
            'published:done:T1', 'accepted:current:-', 'collected:upcoming:-', 'deposited:upcoming:-', 'closed:upcoming:-',
        ], $this->summary(PickupStatus::Accepted, $history));
    }

    /**
     * @param list<StatusHistory> $history
     *
     * @return list<string>
     */
    private function summary(PickupStatus $current, array $history): array
    {
        $steps = (new PickupRequestTimeline())->build($current, $history);

        return array_map(static fn (TimelineStep $step): string => \sprintf(
            '%s:%s:%s',
            $step->status->value,
            $step->state->value,
            null === $step->reachedAt ? '-' : 'T'.((int) $step->reachedAt->format('j') - 4),
        ), $steps);
    }

    /**
     * Draft -> Published -> Accepted -> Collected -> Deposited -> Closed, $count rows (T1...).
     *
     * @return list<StatusHistory>
     */
    private function nominalHistory(int $count): array
    {
        $chain = [PickupStatus::Draft, PickupStatus::Published, PickupStatus::Accepted, PickupStatus::Collected, PickupStatus::Deposited, PickupStatus::Closed];
        $rows = [];
        for ($i = 1; $i <= $count; ++$i) {
            $rows[] = $this->row($chain[$i - 1], $chain[$i], $i);
        }

        return $rows;
    }

    private function row(PickupStatus $from, PickupStatus $to, int $day): StatusHistory
    {
        $at = new \DateTimeImmutable(\sprintf('2027-01-%02d 10:00:00', 4 + $day), new \DateTimeZone('Europe/Paris'));

        return new StatusHistory($this->request, null, $from, $to, $at);
    }
}
