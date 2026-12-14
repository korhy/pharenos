<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PickupRequest;
use App\Validator\AvailabilitySlots;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Step 2: address, access, phone, comment and from 1 to 5 slots. The slots rule is the class
 * constraint (violations on `slots`).
 */
#[AvailabilitySlots]
final class LocationData
{
    #[Assert\NotBlank(message: 'pickup_location.street.not_blank')]
    #[Assert\Length(max: 255, maxMessage: 'pickup_location.street.too_long')]
    public string $street = '';

    #[Assert\NotBlank(message: 'pickup_location.postal_code.not_blank')]
    #[Assert\Regex(pattern: '/^\d{5}$/D', message: 'pickup_location.postal_code.invalid')]
    public string $postalCode = '';

    #[Assert\NotBlank(message: 'pickup_location.city.not_blank')]
    #[Assert\Length(max: 120, maxMessage: 'pickup_location.city.too_long')]
    public string $city = '';

    #[Assert\Length(max: 255, maxMessage: 'pickup_location.access_info.too_long')]
    public ?string $accessInfo = null;

    /** French number: 0X or +33X followed by 8 digits, spaces, dots or dashes allowed. */
    #[Assert\Regex(pattern: '/^(?:\+33|0)\s?[1-9](?:[\s.-]?\d{2}){4}$/D', message: 'pickup_location.contact_phone.invalid')]
    public ?string $contactPhone = null;

    #[Assert\Length(max: 1000, maxMessage: 'pickup_location.comment.too_long')]
    public ?string $comment = null;

    /** @var list<SlotData> */
    #[Assert\Count(min: 1, max: 5, minMessage: 'pickup_location.slots.too_few', maxMessage: 'pickup_location.slots.too_many')]
    #[Assert\Valid]
    public array $slots = [];

    public static function blank(): self
    {
        $data = new self();
        $data->slots = [new SlotData()];

        return $data;
    }

    public static function fromRequest(PickupRequest $request): self
    {
        $data = new self();
        $data->street = $request->getStreet() ?? '';
        $data->postalCode = $request->getPostalCode() ?? '';
        $data->city = $request->getCity() ?? '';
        $data->accessInfo = $request->getAccessInfo();
        $data->contactPhone = $request->getContactPhone();
        $data->comment = $request->getComment();
        foreach ($request->getAvailabilitySlots() as $slot) {
            $data->slots[] = SlotData::fromSlot($slot);
        }
        if ([] === $data->slots) {
            $data->slots = [new SlotData()];
        }

        return $data;
    }
}
