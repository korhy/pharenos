<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PaymentStatus;
use App\Repository\PaymentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The payment of a request: amounts frozen in cents when the checkout is launched. Its state only
 * changes from the Stripe webhook handler (CLAUDE.md rule 12).
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payment')]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'payment')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private PickupRequest $pickupRequest;

    #[ORM\Column]
    private int $amountCents = 0;

    #[ORM\Column]
    private int $platformFeeCents = 0;

    #[ORM\Column]
    private int $collectorAmountCents = 0;

    #[ORM\Column(length: 3, options: ['fixed' => true, 'default' => 'EUR'])]
    private string $currency = 'EUR';

    #[ORM\Column(length: 20, enumType: PaymentStatus::class, options: ['default' => 'pending'])]
    private PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $checkoutSessionId = null;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $paymentIntentId = null;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $transferId = null;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $refundId = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $transferredAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    public function __construct(PickupRequest $pickupRequest)
    {
        $this->pickupRequest = $pickupRequest;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPickupRequest(): PickupRequest
    {
        return $this->pickupRequest;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getPlatformFeeCents(): int
    {
        return $this->platformFeeCents;
    }

    public function getCollectorAmountCents(): int
    {
        return $this->collectorAmountCents;
    }

    /**
     * Freezes the amounts of the checkout being launched.
     */
    public function freezeAmounts(int $amountCents, int $platformFeeCents, int $collectorAmountCents): static
    {
        $this->amountCents = $amountCents;
        $this->platformFeeCents = $platformFeeCents;
        $this->collectorAmountCents = $collectorAmountCents;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function isCharged(): bool
    {
        return $this->status->isCharged();
    }

    public function isPaid(): bool
    {
        return PaymentStatus::Paid === $this->status;
    }

    public function getCheckoutSessionId(): ?string
    {
        return $this->checkoutSessionId;
    }

    public function setCheckoutSessionId(?string $checkoutSessionId): static
    {
        $this->checkoutSessionId = $checkoutSessionId;

        return $this;
    }

    public function getPaymentIntentId(): ?string
    {
        return $this->paymentIntentId;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    /**
     * Called by PaymentConfirmer on a verified webhook only.
     */
    public function markPaid(?string $paymentIntentId, \DateTimeImmutable $paidAt): static
    {
        $this->status = PaymentStatus::Paid;
        $this->paymentIntentId = $paymentIntentId;
        $this->paidAt = $paidAt;

        return $this;
    }
}
