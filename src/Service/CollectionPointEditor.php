<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CollectionPoint;
use App\Geo\Exception\AddressNotFound;
use App\Geo\Exception\GeocodingUnavailable;
use App\Geo\Geocoder;
use App\Repository\CollectionPointRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saves a collection point from the administration: the address is geocoded when the point is new
 * or when its street, postal code or city changed, so an hours-only edit never calls the geocoder.
 */
final readonly class CollectionPointEditor
{
    private const array ADDRESS_FIELDS = ['street', 'postalCode', 'city'];

    public function __construct(
        private Geocoder $geocoder,
        private CollectionPointRepository $repository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws AddressNotFound      the address is not recognised; nothing is persisted
     * @throws GeocodingUnavailable the geocoding service failed; nothing is persisted
     */
    public function save(CollectionPoint $point): void
    {
        if ($this->needsGeocoding($point)) {
            $point->locate($this->geocoder->geocode($point->getStreet(), $point->getPostalCode(), $point->getCity()));
        }

        $this->repository->save($point);
    }

    private function needsGeocoding(CollectionPoint $point): bool
    {
        if (!$this->entityManager->contains($point)) {
            return true;
        }

        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($point);
        $current = [
            'street' => $point->getStreet(),
            'postalCode' => $point->getPostalCode(),
            'city' => $point->getCity(),
        ];
        foreach (self::ADDRESS_FIELDS as $field) {
            if (($original[$field] ?? null) !== $current[$field]) {
                return true;
            }
        }

        return false;
    }
}
