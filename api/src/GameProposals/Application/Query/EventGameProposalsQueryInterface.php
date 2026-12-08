<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

interface EventGameProposalsQueryInterface
{
    /**
     * Story 57.3: the active proposals of an event, with their author's public name. Story 57.4: the votes and owners
     * among the members still registered, and the viewer's own choices.
     *
     * @return list<array{id: string, igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null, proposedAt: string, authorId: string, authorName: string, votes: int, owners: int, myVote: bool, myOwned: bool, selectedRank: int|null, steamAppId: int|null}>
     */
    public function activeProposals(string $eventId, ?string $viewerId): array;

    /**
     * Story 57.6: the member's proposals an admin took out, with the reason.
     *
     * @return list<array{name: string, reason: string}>
     */
    public function removedFor(string $eventId, string $userId): array;

    /** Story 57.4: the members registered to the event (cancelled ones aside). */
    public function countRegistrants(string $eventId): int;
}
