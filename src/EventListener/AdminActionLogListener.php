<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Admin\AdminAuditable;
use App\Entity\AdminActionLog;
use App\Entity\User;
use App\Enum\AdminAction;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\ClassMetadata;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Writes the admin action log (ADR 0007): creations and updates of AdminAuditable entities made
 * by a logged-in administrator. Change sets are read in onFlush; the rows are written after the
 * main flush, when the ids of the created entities exist.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AdminActionLogListener
{
    /** @var list<array{subject: AdminAuditable, user: User, action: AdminAction, changes: array<string, array{old: mixed, new: mixed}>}> */
    private array $pending = [];

    private bool $writing = false;

    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->writing) {
            return;
        }
        $this->pending = [];

        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        $created = [];
        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if (!$entity instanceof AdminAuditable) {
                continue;
            }
            $created[spl_object_id($entity)] = true;
            $changes = [];
            foreach ($this->snapshot($entityManager, $entity) as $field => $value) {
                $changes[$field] = ['old' => null, 'new' => $value];
            }
            $this->pending[] = ['subject' => $entity, 'user' => $user, 'action' => AdminAction::Created, 'changes' => $changes];
        }

        /** @var array<int, array{subject: AdminAuditable, changes: array<string, array{old: mixed, new: mixed}>}> $updates */
        $updates = [];
        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof AdminAuditable) {
                continue;
            }
            $metadata = $entityManager->getClassMetadata($entity::class);
            $changes = [];
            foreach ($unitOfWork->getEntityChangeSet($entity) as $field => $change) {
                if (!$metadata->hasField($field) || !\is_array($change)) {
                    continue;
                }
                $old = $this->normalize($change[0]);
                $new = $this->normalize($change[1]);
                if ($old !== $new) {
                    $changes[$field] = ['old' => $old, 'new' => $new];
                }
            }
            $updates[spl_object_id($entity)] = ['subject' => $entity, 'changes' => $changes];
        }

        foreach ($unitOfWork->getScheduledCollectionUpdates() as $collection) {
            $owner = $collection->getOwner();
            if (!$owner instanceof AdminAuditable || isset($created[spl_object_id($owner)])) {
                continue;
            }
            $field = $collection->getMapping()['fieldName'];
            $old = $this->sortedIds($collection->getSnapshot());
            $new = $this->sortedIds($collection->toArray());
            if ($old !== $new) {
                $updates[spl_object_id($owner)] ??= ['subject' => $owner, 'changes' => []];
                $updates[spl_object_id($owner)]['changes'][$field] = ['old' => $old, 'new' => $new];
            }
        }

        foreach ($updates as $update) {
            if ([] !== $update['changes']) {
                $this->pending[] = ['subject' => $update['subject'], 'user' => $user, 'action' => AdminAction::Updated, 'changes' => $update['changes']];
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->writing || [] === $this->pending) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];
        $this->writing = true;
        try {
            $entityManager = $args->getObjectManager();
            $now = $this->clock->now();
            foreach ($pending as $entry) {
                $subjectId = $this->identifierOf($entityManager, $entry['subject']);
                $userId = $entry['user']->getId();
                if (null === $subjectId || null === $userId) {
                    continue;
                }
                $admin = $entityManager->getReference(User::class, $userId);
                if (!$admin instanceof User) {
                    continue;
                }
                $entityManager->persist(new AdminActionLog(
                    $admin,
                    $entry['action'],
                    (new \ReflectionClass($entry['subject']))->getShortName(),
                    $subjectId,
                    $entry['changes'],
                    $now,
                ));
            }
            $entityManager->flush();
        } finally {
            $this->writing = false;
        }
    }

    /**
     * Every mapped column (but the id) and every collection association, as JSON-friendly values.
     *
     * @return array<string, mixed>
     */
    private function snapshot(EntityManagerInterface $entityManager, AdminAuditable $entity): array
    {
        $metadata = $entityManager->getClassMetadata($entity::class);
        $values = [];
        foreach ($metadata->getFieldNames() as $field) {
            if ($metadata->isIdentifier($field)) {
                continue;
            }
            $values[$field] = $this->normalize($metadata->getFieldValue($entity, $field));
        }
        foreach ($metadata->getAssociationNames() as $association) {
            if ($metadata->isCollectionValuedAssociation($association)) {
                $collection = $metadata->getFieldValue($entity, $association);
                $values[$association] = $collection instanceof Collection ? $this->sortedIds($collection->toArray()) : [];
            }
        }

        return $values;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DATE_ATOM);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $entities
     *
     * @return list<int>
     */
    private function sortedIds(array $entities): array
    {
        $ids = [];
        foreach ($entities as $entity) {
            $id = \is_object($entity) && method_exists($entity, 'getId') ? $entity->getId() : null;
            if (\is_int($id)) {
                $ids[] = $id;
            }
        }
        sort($ids);

        return $ids;
    }

    private function identifierOf(EntityManagerInterface $entityManager, object $entity): ?int
    {
        /** @var ClassMetadata<object> $metadata */
        $metadata = $entityManager->getClassMetadata($entity::class);
        $identifier = $metadata->getIdentifierValues($entity);
        $id = reset($identifier);

        return \is_int($id) ? $id : null;
    }
}
