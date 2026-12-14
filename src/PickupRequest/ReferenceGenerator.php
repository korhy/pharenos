<?php

declare(strict_types=1);

namespace App\PickupRequest;

use App\Repository\PickupRequestRepository;

/**
 * Human-readable unique reference: « PH- » + 8 characters of Crockford's base32 (no I, L, O, U).
 */
final readonly class ReferenceGenerator
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const int LENGTH = 8;
    private const int MAX_ATTEMPTS = 10;

    public function __construct(
        private PickupRequestRepository $pickupRequests,
    ) {
    }

    public function generate(): string
    {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; ++$attempt) {
            $reference = 'PH-';
            for ($index = 0; $index < self::LENGTH; ++$index) {
                $reference .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
            if (!$this->pickupRequests->referenceExists($reference)) {
                return $reference;
            }
        }

        throw new \RuntimeException('Could not generate a unique reference.');
    }
}
