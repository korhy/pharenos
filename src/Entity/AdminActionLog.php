<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AdminAction;
use App\Repository\AdminActionLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One row per create/update of an admin-managed entity, or per decision on a collector profile
 * (ADR 0007). Append-only.
 */
#[ORM\Entity(repositoryClass: AdminActionLogRepository::class)]
#[ORM\Table(name: 'admin_action_log')]
#[ORM\Index(name: 'idx_admin_action_log_subject', columns: ['subject_type', 'subject_id'])]
#[ORM\Index(name: 'idx_admin_action_log_occurred_at', columns: ['occurred_at'])]
class AdminActionLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param array<string, array{old: mixed, new: mixed}>|null $changes
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $admin,
        #[ORM\Column(length: 20, enumType: AdminAction::class)]
        private AdminAction $action,
        /** Short class name of the subject (e.g. DeviceCategory). */
        #[ORM\Column(length: 100)]
        private string $subjectType,
        #[ORM\Column]
        private int $subjectId,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $changes,
        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAdmin(): User
    {
        return $this->admin;
    }

    public function getAction(): AdminAction
    {
        return $this->action;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): int
    {
        return $this->subjectId;
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function getChanges(): array
    {
        return $this->changes ?? [];
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
