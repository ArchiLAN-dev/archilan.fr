<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

interface EventGameProposalsQueryInterface
{
    /**
     * Story 57.3: the active proposals of an event, oldest first, with their author's public name.
     *
     * @return list<array{id: string, igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null, proposedAt: string, authorId: string, authorName: string}>
     */
    public function activeProposals(string $eventId): array;
}
