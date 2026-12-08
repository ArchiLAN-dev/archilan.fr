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

    public function activeProposals(string $eventId): array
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
                // The community pseudo when the member set one, else the account name.
                'COALESCE(cp.display_name, u.display_name) AS author_name',
            )
            ->from('game_proposal', 'p')
            ->leftJoin('p', '"user"', 'u', 'u.id = p.proposed_by')
            ->leftJoin('p', 'community_profile', 'cp', 'cp.user_id = p.proposed_by')
            ->where($qb->expr()->eq('p.event_id', ':eventId'))
            ->andWhere($qb->expr()->isNull('p.withdrawn_at'))
            ->setParameter('eventId', $eventId)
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
            ];
        }

        return $result;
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
