<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Entity\GameProposal;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Story 57.3: the games proposed for an event, readable by anyone who can see the event; the viewer's own proposals
 * are marked, and `canPropose` says whether the viewer may add one (registered, vote open, under the limit). Story
 * 57.4: ranked by votes, then owners, then age; the totals are public, the viewer sees their own choices. Story 57.5:
 * the games the organisers retained come first, in their order.
 */
final readonly class EventGameProposals
{
    public function __construct(
        private EventRepositoryInterface $events,
        private RegistrationRepositoryInterface $registrations,
        private EventGameProposalsQueryInterface $query,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{
     *     vote: array{closesAt: string, open: bool, proposalsOpen: bool},
     *     limit: int,
     *     registered: bool,
     *     canPropose: bool,
     *     registrants: int,
     *     myRemoved: list<array{name: string, reason: string}>,
     *     proposals: list<array{id: string, igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null, proposedAt: string, authorName: string, votes: int, owners: int, myVote: bool, myOwned: bool, selectedRank: int|null, steamAppId: int|null, mine: bool, tooSmall: bool}>,
     * }|null null when the event is not visible or has no vote
     */
    public function forEvent(string $eventId, ?string $viewerId): ?array
    {
        $event = $this->events->findById($eventId);
        $closesAt = $event?->getGameVoteClosesAt();
        if (null === $event || !$event->isVisiblePublicly() || null === $closesAt) {
            return null;
        }

        $now = $this->clock->now();
        $open = $event->isGameVoteOpen($now);
        $proposalsOpen = $event->areGameProposalsOpen($now);
        $registration = null === $viewerId ? null : $this->registrations->findByEventAndUser($eventId, $viewerId);
        $registered = null !== $registration && $registration->isReserved();

        $registrants = $this->query->countRegistrants($eventId);
        $proposals = [];
        $mine = 0;
        foreach ($this->query->activeProposals($eventId, $registered ? $viewerId : null) as $row) {
            $isMine = null !== $viewerId && $row['authorId'] === $viewerId;
            $mine += $isMine ? 1 : 0;
            unset($row['authorId']);
            $proposals[] = [
                ...$row,
                'mine' => $isMine,
                'tooSmall' => GameProposalRanking::tooSmall($row['maxPlayersOnline'], $row['maxPlayersOffline'], $registrants),
            ];
        }

        return [
            'vote' => ['closesAt' => $closesAt->format(\DateTimeInterface::ATOM), 'open' => $open, 'proposalsOpen' => $proposalsOpen],
            'limit' => GameProposal::MAX_ACTIVE_PER_MEMBER,
            'registered' => $registered,
            'canPropose' => $proposalsOpen && $registered && $mine < GameProposal::MAX_ACTIVE_PER_MEMBER,
            'registrants' => $registrants,
            // Story 57.6: the author sees why the organisers took their proposal out.
            'myRemoved' => null === $viewerId ? [] : $this->query->removedFor($eventId, $viewerId),
            'proposals' => GameProposalRanking::rank($proposals),
        ];
    }
}
