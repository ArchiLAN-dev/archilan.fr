<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

interface AdminGameProposalsQueryInterface
{
    /**
     * Story 57.6: every proposal of the event an author did not withdraw, the ones an admin took out included, with
     * the names of their author, voters and owners (members still registered).
     *
     * @return list<array{id: string, igdbId: int, name: string, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null, proposedAt: string, authorName: string, selectedRank: int|null, removed: bool, removalReason: string|null, voters: list<string>, owners: list<string>}>
     */
    public function proposals(string $eventId): array;
}
