<?php

declare(strict_types=1);

namespace App\Sessions\Infrastructure\Doctrine;

use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSetAsideCheckRepository implements SetAsideCheckRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function findBySlot(string $sessionId, int $slotIndex): array
    {
        return $this->entityManager->getRepository(SetAsideCheck::class)->findBy(
            ['sessionId' => $sessionId, 'slotIndex' => $slotIndex],
            ['locationName' => 'ASC'],
        );
    }

    public function find(string $sessionId, int $slotIndex, int $locationId): ?SetAsideCheck
    {
        return $this->entityManager->find(SetAsideCheck::class, ['sessionId' => $sessionId, 'slotIndex' => $slotIndex, 'locationId' => $locationId]);
    }

    public function countBySession(string $sessionId): array
    {
        $qb = $this->entityManager->getConnection()->createQueryBuilder();
        $rows = $qb->select('slot_index', 'COUNT(*) AS n')
            ->from('session_set_aside_check')
            ->where($qb->expr()->eq('session_id', ':sessionId'))
            ->groupBy('slot_index')
            ->setParameter('sessionId', $sessionId)
            ->executeQuery()
            ->fetchAllAssociative();

        $counts = [];
        foreach ($rows as $row) {
            if (is_numeric($row['slot_index']) && is_numeric($row['n'])) {
                $counts[(int) $row['slot_index']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    public function save(SetAsideCheck $check): void
    {
        $this->entityManager->persist($check);
        $this->entityManager->flush();
    }

    public function remove(SetAsideCheck $check): void
    {
        $this->entityManager->remove($check);
        $this->entityManager->flush();
    }

    public function isSeeded(string $sessionId, int $slotIndex): bool
    {
        return null !== $this->entityManager->find(SetAsideSeed::class, ['sessionId' => $sessionId, 'slotIndex' => $slotIndex]);
    }

    /**
     * `INSERT ... ON CONFLICT DO NOTHING` in one transaction: two pushes of the same slot at once, or a player setting
     * one of these checks aside meanwhile, must not close the entity manager with a unique violation (the pruning
     * right after, and the request, would fail with it). The slot's seed row is the gate: the push that loses the
     * race writes nothing.
     */
    public function seed(SetAsideSeed $seed, array $checks): void
    {
        $this->entityManager->getConnection()->transactional(static function (Connection $connection) use ($seed, $checks): void {
            $seeded = $connection->executeStatement(
                'INSERT INTO session_set_aside_seed (session_id, slot_index, seeded_at)
                 VALUES (:session, :slotIndex, :seededAt)
                 ON CONFLICT DO NOTHING',
                ['session' => $seed->getSessionId(), 'slotIndex' => $seed->getSlotIndex(), 'seededAt' => $seed->getSeededAt()],
                ['seededAt' => Types::DATETIMETZ_IMMUTABLE],
            );
            if (1 !== $seeded) {
                return;
            }

            foreach ($checks as $check) {
                $connection->executeStatement(
                    'INSERT INTO session_set_aside_check (session_id, slot_index, location_id, location_name, set_aside_by, created_at, origin)
                     VALUES (:session, :slotIndex, :locationId, :locationName, :setAsideBy, :createdAt, :origin)
                     ON CONFLICT DO NOTHING',
                    [
                        'session' => $check->getSessionId(),
                        'slotIndex' => $check->getSlotIndex(),
                        'locationId' => $check->getLocationId(),
                        'locationName' => $check->getLocationName(),
                        'setAsideBy' => $check->getSetAsideBy(),
                        'createdAt' => $check->getCreatedAt(),
                        'origin' => $check->getOrigin(),
                    ],
                    ['createdAt' => Types::DATETIMETZ_IMMUTABLE],
                );
            }
        });
    }
}
