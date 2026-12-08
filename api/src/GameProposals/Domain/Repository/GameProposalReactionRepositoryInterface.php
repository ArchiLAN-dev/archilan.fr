<?php

declare(strict_types=1);

namespace App\GameProposals\Domain\Repository;

use App\GameProposals\Domain\Entity\GameProposalReaction;

interface GameProposalReactionRepositoryInterface
{
    public function find(string $proposalId, string $userId): ?GameProposalReaction;

    /** Story 57.4: whether a member other than `$exceptUserId`, still registered, votes for the proposal. */
    public function hasOtherActiveVoter(string $proposalId, string $eventId, string $exceptUserId): bool;

    public function save(GameProposalReaction $reaction): void;
}
