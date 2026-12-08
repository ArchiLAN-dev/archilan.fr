<?php

declare(strict_types=1);

namespace App\GameProposals\Infrastructure\Doctrine;

use App\GameProposals\Domain\Entity\GameProposalReaction;
use App\GameProposals\Domain\Repository\GameProposalReactionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineGameProposalReactionRepository implements GameProposalReactionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function find(string $proposalId, string $userId): ?GameProposalReaction
    {
        return $this->entityManager->find(GameProposalReaction::class, ['proposalId' => $proposalId, 'userId' => $userId]);
    }

    public function hasOtherActiveVoter(string $proposalId, string $eventId, string $exceptUserId): bool
    {
        $found = $this->entityManager->getConnection()->fetchOne(
            'SELECT 1 FROM game_proposal_reaction gr
             JOIN registration r ON r.user_id = gr.user_id AND r.event_id = :eventId AND r.status <> :cancelled
             WHERE gr.proposal_id = :proposalId AND gr.voted = true AND gr.user_id <> :userId
             LIMIT 1',
            ['eventId' => $eventId, 'cancelled' => 'cancelled', 'proposalId' => $proposalId, 'userId' => $exceptUserId],
        );

        return false !== $found;
    }

    public function save(GameProposalReaction $reaction): void
    {
        $this->entityManager->persist($reaction);
        $this->entityManager->flush();
    }
}
