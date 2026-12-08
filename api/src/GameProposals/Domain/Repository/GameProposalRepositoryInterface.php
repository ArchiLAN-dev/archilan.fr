<?php

declare(strict_types=1);

namespace App\GameProposals\Domain\Repository;

use App\GameProposals\Domain\Entity\GameProposal;

interface GameProposalRepositoryInterface
{
    public function find(string $id): ?GameProposal;

    /** The active (not withdrawn) proposal of this game for this event, if any. */
    public function findActive(string $eventId, int $igdbId): ?GameProposal;

    public function countActiveBy(string $eventId, string $userId): int;

    /** Persists and flushes; a second active proposal of the same game for the same event breaks the unique index. */
    public function save(GameProposal $proposal): void;
}
