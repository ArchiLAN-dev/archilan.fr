<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

use App\Events\Domain\Repository\EventRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * Story 57.6: the admin's view of the vote: its settings, and every proposal with who proposed, voted for and owns
 * it (the names stay with the admins), the size warning, the programme and the ones taken out. Active proposals come
 * in the public order (programme, then votes); the removed ones last.
 */
final readonly class AdminGameProposals
{
    public function __construct(
        private EventRepositoryInterface $events,
        private AdminGameProposalsQueryInterface $query,
        private EventGameProposalsQueryInterface $publicQuery,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{
     *     vote: array{closesAt: string, open: bool, proposalsOpen: bool, proposalsClosedByAdmin: bool},
     *     registrants: int,
     *     proposals: list<array{id: string, igdbId: int, name: string, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null, proposedAt: string, authorName: string, selectedRank: int|null, removed: bool, removalReason: string|null, voters: list<string>, owners: list<string>, tooSmall: bool}>,
     * }|null null when the event has no vote
     */
    public function forEvent(string $eventId): ?array
    {
        $event = $this->events->findById($eventId);
        $closesAt = $event?->getGameVoteClosesAt();
        if (null === $event || null === $closesAt) {
            return null;
        }

        $now = $this->clock->now();
        $registrants = $this->publicQuery->countRegistrants($eventId);
        $rows = [];
        $order = [];
        $removed = [];
        foreach ($this->query->proposals($eventId) as $row) {
            $row['tooSmall'] = GameProposalRanking::tooSmall($row['maxPlayersOnline'], $row['maxPlayersOffline'], $registrants);
            if ($row['removed']) {
                $removed[] = $row;
                continue;
            }
            $rows[$row['id']] = $row;
            $order[] = ['id' => $row['id'], 'votes' => count($row['voters']), 'owners' => count($row['owners']), 'proposedAt' => $row['proposedAt'], 'selectedRank' => $row['selectedRank']];
        }
        $active = array_map(static fn (array $key): array => $rows[$key['id']], GameProposalRanking::rank($order));

        return [
            'vote' => [
                'closesAt' => $closesAt->format(\DateTimeInterface::ATOM),
                'open' => $event->isGameVoteOpen($now),
                'proposalsOpen' => $event->areGameProposalsOpen($now),
                'proposalsClosedByAdmin' => $event->areGameProposalsClosedByAdmin(),
            ],
            'registrants' => $registrants,
            'proposals' => [...$active, ...$removed],
        ];
    }
}
