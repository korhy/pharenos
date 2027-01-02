<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PaymentStatus;
use App\Enum\RefundState;
use App\Repository\PaymentRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * The payment of a request: amounts frozen in cents when the checkout is launched. Its status only
 * changes on a verified Stripe webhook (CLAUDE.md rule 12). The refund request and failure dates are
 * ours: also written by the cancellation and the worker.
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

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $refundRequestedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $refundFailedAt = null;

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

    public function getRefundId(): ?string
    {
        return $this->refundId;
    }

    public function getRefundRequestedAt(): ?\DateTimeImmutable
    {
        return $this->refundRequestedAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getRefundFailedAt(): ?\DateTimeImmutable
    {
        return $this->refundFailedAt;
    }

    /** What the requester is told about the refund; null when none was asked for. */
    public function getRefundState(): ?RefundState
    {
        return match (true) {
            null === $this->refundRequestedAt => null,
            PaymentStatus::Refunded === $this->status => RefundState::Refunded,
            null !== $this->refundFailedAt => RefundState::Failed,
            default => RefundState::Pending,
        };
    }

    /**
     * Records that the full amount must be given back. The payment stays paid until Stripe confirms.
     */
    public function requestRefund(\DateTimeImmutable $at): static
    {
        if (!$this->isPaid()) {
            throw new \LogicException('Only a paid payment can be refunded.');
        }
        $this->refundRequestedAt ??= $at;

        return $this;
    }

    public function markRefundSent(string $refundId): static
    {
        $this->refundId = $refundId;
        $this->refundFailedAt = null;

        return $this;
    }

    /**
     * Called by RefundTracker on a verified webhook only.
     */
    public function markRefunded(string $refundId, \DateTimeImmutable $at): static
    {
        $this->status = PaymentStatus::Refunded;
        $this->refundId = $refundId;
        $this->refundedAt = $at;
        $this->refundFailedAt = null;

        return $this;
    }

    /**
     * Also undoes a confirmed refund that Stripe later reports as failed: the money is still held.
     */
    public function markRefundFailed(?string $refundId, \DateTimeImmutable $at): static
    {
        $this->status = PaymentStatus::Paid;
        $this->refundId = $refundId ?? $this->refundId;
        $this->refundedAt = null;
        $this->refundFailedAt = $at;

        return $this;
    }
}
