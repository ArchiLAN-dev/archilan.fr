<?php

declare(strict_types=1);

namespace App\GameProposals\Infrastructure\Dbal;

use App\GameProposals\Application\Query\EventGameProposalsQueryInterface;
use Doctrine\DBAL\Connection;

final readonly class DbalEventGameProposalsQuery implements EventGameProposalsQueryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function activeProposals(string $eventId, ?string $viewerId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $rows = $qb
            ->select(
                'p.id',
                'p.igdb_id',
                'p.name',
                'p.slug',
                'p.cover_url',
                'p.platforms',
                'p.max_players_online',
                'p.max_players_offline',
                'p.proposed_at',
                'p.proposed_by',
                'p.selected_rank',
                'p.steam_app_id',
                // The community pseudo when the member set one, else the account name.
                'COALESCE(cp.display_name, u.display_name) AS author_name',
                // Story 57.4: the votes and owners still registered (a cancelled registration no longer counts).
                'COUNT(r.id) FILTER (WHERE gr.voted) AS votes',
                'COUNT(r.id) FILTER (WHERE gr.owns) AS owners',
                'BOOL_OR(gr.voted AND gr.user_id = :viewerId) AS my_vote',
                'BOOL_OR(gr.owns AND gr.user_id = :viewerId) AS my_owned',
            )
            ->from('game_proposal', 'p')
            ->leftJoin('p', '"user"', 'u', 'u.id = p.proposed_by')
            ->leftJoin('p', 'community_profile', 'cp', 'cp.user_id = p.proposed_by')
            ->leftJoin('p', 'game_proposal_reaction', 'gr', 'gr.proposal_id = p.id')
            ->leftJoin('gr', 'registration', 'r', "r.user_id = gr.user_id AND r.event_id = p.event_id AND r.status <> 'cancelled'")
            ->where($qb->expr()->eq('p.event_id', ':eventId'))
            ->andWhere($qb->expr()->isNull('p.withdrawn_at'))
            // Story 57.6: a proposal an admin took out leaves the list.
            ->andWhere($qb->expr()->isNull('p.removed_by_admin_at'))
            ->setParameter('eventId', $eventId)
            ->setParameter('viewerId', $viewerId ?? '')
            ->groupBy('p.id', 'u.display_name', 'cp.display_name')
            ->orderBy('p.proposed_at', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'id' => is_string($row['id']) ? $row['id'] : '',
                'igdbId' => is_numeric($row['igdb_id']) ? (int) $row['igdb_id'] : 0,
                'name' => is_string($row['name']) ? $row['name'] : '',
                'slug' => is_string($row['slug']) ? $row['slug'] : '',
                'coverUrl' => is_string($row['cover_url']) ? $row['cover_url'] : null,
                'platforms' => self::platforms($row['platforms']),
                'maxPlayersOnline' => is_numeric($row['max_players_online']) ? (int) $row['max_players_online'] : null,
                'maxPlayersOffline' => is_numeric($row['max_players_offline']) ? (int) $row['max_players_offline'] : null,
                'proposedAt' => self::isoDate($row['proposed_at']),
                'authorId' => is_string($row['proposed_by']) ? $row['proposed_by'] : '',
                'authorName' => is_string($row['author_name']) && '' !== $row['author_name'] ? $row['author_name'] : 'Un membre',
                'votes' => is_numeric($row['votes']) ? (int) $row['votes'] : 0,
                'owners' => is_numeric($row['owners']) ? (int) $row['owners'] : 0,
                'myVote' => true === $row['my_vote'],
                'myOwned' => true === $row['my_owned'],
                'selectedRank' => is_numeric($row['selected_rank']) ? (int) $row['selected_rank'] : null,
                'steamAppId' => is_numeric($row['steam_app_id']) ? (int) $row['steam_app_id'] : null,
            ];
        }

        return $result;
    }

    public function removedFor(string $eventId, string $userId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $rows = $qb
            ->select('p.name', 'p.removal_reason')
            ->from('game_proposal', 'p')
            ->where($qb->expr()->eq('p.event_id', ':eventId'))
            ->andWhere($qb->expr()->eq('p.proposed_by', ':userId'))
            ->andWhere($qb->expr()->isNotNull('p.removed_by_admin_at'))
            ->andWhere($qb->expr()->isNull('p.withdrawn_at'))
            ->orderBy('p.removed_by_admin_at')
            ->addOrderBy('p.id')
            ->setParameter('eventId', $eventId)
            ->setParameter('userId', $userId)
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'name' => is_string($row['name']) ? $row['name'] : '',
            'reason' => is_string($row['removal_reason']) ? $row['removal_reason'] : '',
        ], $rows);
    }

    public function countRegistrants(string $eventId): int
    {
        $count = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM registration WHERE event_id = :eventId AND status <> 'cancelled'",
            ['eventId' => $eventId],
        );

        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * @return list<string>
     */
    private static function platforms(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_values(array_filter($decoded, is_string(...))) : [];
    }

    private static function isoDate(mixed $value): string
    {
        if (!is_string($value) || '' === $value) {
            return '';
        }

        try {
            return new \DateTimeImmutable($value)->format(\DateTimeInterface::ATOM);
        } catch (\Exception) {
            return '';
        }
    }
}
