<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

interface EventRegistrantsQueryInterface
{
    /**
     * Story 57.5: the members registered to the event (cancelled ones aside), to tell them the games of the evening.
     *
     * @return list<array{userId: string, displayName: string, email: string}>
     */
    public function registrants(string $eventId): array;
}
