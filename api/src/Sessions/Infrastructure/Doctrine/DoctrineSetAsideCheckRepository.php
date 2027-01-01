<?php

declare(strict_types=1);

namespace App\Sessions\Infrastructure\Doctrine;

use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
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

    public function seed(SetAsideSeed $seed, array $checks): void
    {
        foreach ($checks as $check) {
            $this->entityManager->persist($check);
        }
        $this->entityManager->persist($seed);
        $this->entityManager->flush();
    }
}
