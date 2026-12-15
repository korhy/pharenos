<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Entity\StatusHistory;
use App\Enum\PickupStatus;

/**
 * The timeline of a request, a pure function of its current status and its chronological history.
 * Nominal path: Published, Accepted, Collected, Deposited, Closed. A cancelled or expired request
 * shows the steps crossed before, then its final status. The date of a step is the last entry
 * towards its status; steps beyond the current status are upcoming, even after a withdrawal.
 */
final class PickupRequestTimeline
{
    private const array NOMINAL = [
        PickupStatus::Published,
        PickupStatus::Accepted,
        PickupStatus::Collected,
        PickupStatus::Deposited,
        PickupStatus::Closed,
    ];

    /**
     * @param list<StatusHistory> $history oldest first
     *
     * @return list<TimelineStep>
     */
    public function build(PickupStatus $current, array $history): array
    {
        $reachedAt = [];
        $origin = [];
        foreach ($history as $row) {
            $reachedAt[$row->getToStatus()->value] = $row->getCreatedAt();
            $origin[$row->getToStatus()->value] = $row->getFromStatus();
        }

        if (PickupStatus::Cancelled === $current || PickupStatus::Expired === $current) {
            return $this->buildEnded($current, $reachedAt, $origin[$current->value] ?? null);
        }

        $currentIndex = array_search($current, self::NOMINAL, true);
        if (false === $currentIndex) {
            return [];
        }

        $steps = [];
        foreach (self::NOMINAL as $index => $status) {
            $steps[] = match (true) {
                $index < $currentIndex => new TimelineStep($status, TimelineStepState::Done, $reachedAt[$status->value] ?? null),
                $index === $currentIndex => new TimelineStep($status, TimelineStepState::Current, $reachedAt[$status->value] ?? null),
                default => new TimelineStep($status, TimelineStepState::Upcoming, null),
            };
        }

        return $steps;
    }

    /**
     * @param array<string, \DateTimeImmutable> $reachedAt
     *
     * @return list<TimelineStep>
     */
    private function buildEnded(PickupStatus $final, array $reachedAt, ?PickupStatus $from): array
    {
        $steps = [];
        $lastIndex = null === $from ? false : array_search($from, self::NOMINAL, true);
        if (false !== $lastIndex) {
            foreach (\array_slice(self::NOMINAL, 0, $lastIndex + 1) as $status) {
                $steps[] = new TimelineStep($status, TimelineStepState::Done, $reachedAt[$status->value] ?? null);
            }
        }
        $steps[] = new TimelineStep($final, TimelineStepState::Current, $reachedAt[$final->value] ?? null);

        return $steps;
    }
}
