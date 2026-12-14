<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StripeEventRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A Stripe event already received: its id (primary key) makes the webhook idempotent (ADR 0008).
 */
#[ORM\Entity(repositoryClass: StripeEventRepository::class)]
#[ORM\Table(name: 'stripe_event')]
class StripeEvent
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $id,
        #[ORM\Column(length: 100)]
        private string $type,
        #[ORM\Column]
        private \DateTimeImmutable $receivedAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getReceivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
