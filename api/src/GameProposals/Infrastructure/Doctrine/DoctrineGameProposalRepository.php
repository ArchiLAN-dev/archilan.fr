<?php

declare(strict_types=1);

namespace App\GameProposals\Infrastructure\Doctrine;

use App\GameProposals\Domain\Entity\GameProposal;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineGameProposalRepository implements GameProposalRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function find(string $id): ?GameProposal
    {
        return $this->entityManager->find(GameProposal::class, $id);
    }

    public function findActive(string $eventId, int $igdbId): ?GameProposal
    {
        return $this->entityManager->getRepository(GameProposal::class)->findOneBy(['eventId' => $eventId, 'igdbId' => $igdbId, 'withdrawnAt' => null]);
    }

    public function findActiveByEvent(string $eventId): array
    {
        return $this->entityManager->getRepository(GameProposal::class)->findBy(['eventId' => $eventId, 'withdrawnAt' => null, 'removedByAdminAt' => null]);
    }

    public function countActiveBy(string $eventId, string $userId): int
    {
        return $this->entityManager->getRepository(GameProposal::class)->count(['eventId' => $eventId, 'proposedBy' => $userId, 'withdrawnAt' => null, 'removedByAdminAt' => null]);
    }

    public function save(GameProposal $proposal): void
    {
        $this->entityManager->persist($proposal);
        $this->entityManager->flush();
    }
}
