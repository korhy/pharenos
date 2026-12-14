<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\LocationData;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * Slots are in French local time; the 30-day bound is inclusive (start <= now + 30 days).
 */
final class AvailabilitySlotsValidator extends ConstraintValidator
{
    private const string HORIZON = '+30 days';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AvailabilitySlots) {
            throw new UnexpectedTypeException($constraint, AvailabilitySlots::class);
        }
        if (!$value instanceof LocationData) {
            throw new UnexpectedTypeException($value, LocationData::class);
        }

        $now = $this->clock->now();
        $limit = $now->modify(self::HORIZON);
        $seen = [];

        foreach ($value->slots as $slot) {
            $start = $slot->startAt();
            $end = $slot->endAt();
            if (null === $start || null === $end) {
                continue; // reported by the NotNull constraints of the slot
            }

            $message = match (true) {
                $start <= $now => $constraint->pastMessage,
                $start > $limit => $constraint->tooFarMessage,
                $end <= $start => $constraint->endBeforeStartMessage,
                isset($seen[$start->getTimestamp().'/'.$end->getTimestamp()]) => $constraint->duplicateMessage,
                default => null,
            };
            if (null !== $message) {
                $this->context->buildViolation($message)->atPath('slots')->addViolation();

                return;
            }
            $seen[$start->getTimestamp().'/'.$end->getTimestamp()] = true;
        }
    }
}
