<?php

declare(strict_types=1);

namespace App\GameProposals\Infrastructure\Dbal;

use App\GameProposals\Application\Query\AdminGameProposalsQueryInterface;
use Doctrine\DBAL\Connection;

final readonly class DbalAdminGameProposalsQuery implements AdminGameProposalsQueryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function proposals(string $eventId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $rows = $qb
            ->select(
                'p.id', 'p.igdb_id', 'p.name', 'p.platforms', 'p.max_players_online', 'p.max_players_offline', 'p.proposed_at',
                'p.selected_rank', 'p.removed_by_admin_at', 'p.removal_reason', 'COALESCE(cp.display_name, u.display_name) AS author_name',
            )
            ->from('game_proposal', 'p')
            ->leftJoin('p', '"user"', 'u', $qb->expr()->eq('u.id', 'p.proposed_by'))
            ->leftJoin('p', 'community_profile', 'cp', $qb->expr()->eq('cp.user_id', 'p.proposed_by'))
            ->where($qb->expr()->eq('p.event_id', ':eventId'))
            ->andWhere($qb->expr()->isNull('p.withdrawn_at'))
            ->orderBy('p.proposed_at')
            ->addOrderBy('p.id')
            ->setParameter('eventId', $eventId)
            ->executeQuery()
            ->fetchAllAssociative();

        $rq = $this->connection->createQueryBuilder();
        $reactions = $rq
            ->select('gr.proposal_id', 'gr.voted', 'gr.owns', 'COALESCE(cp.display_name, u.display_name) AS member_name')
            ->from('game_proposal_reaction', 'gr')
            ->join('gr', 'game_proposal', 'p', (string) $rq->expr()->and($rq->expr()->eq('p.id', 'gr.proposal_id'), $rq->expr()->eq('p.event_id', ':eventId')))
            // Only the members still registered count, as in the public tallies.
            ->join('gr', 'registration', 'r', (string) $rq->expr()->and(
                $rq->expr()->eq('r.user_id', 'gr.user_id'),
                $rq->expr()->eq('r.event_id', 'p.event_id'),
                $rq->expr()->neq('r.status', ':cancelled'),
            ))
            ->join('gr', '"user"', 'u', $rq->expr()->eq('u.id', 'gr.user_id'))
            ->leftJoin('gr', 'community_profile', 'cp', $rq->expr()->eq('cp.user_id', 'gr.user_id'))
            ->where($rq->expr()->or('gr.voted = TRUE', 'gr.owns = TRUE'))
            ->orderBy('LOWER(COALESCE(cp.display_name, u.display_name))')
            ->setParameter('eventId', $eventId)
            ->setParameter('cancelled', 'cancelled')
            ->executeQuery()
            ->fetchAllAssociative();

        $voters = [];
        $owners = [];
        foreach ($reactions as $reaction) {
            $proposalId = is_string($reaction['proposal_id']) ? $reaction['proposal_id'] : '';
            $name = is_string($reaction['member_name']) && '' !== $reaction['member_name'] ? $reaction['member_name'] : 'Un membre';
            if (true === $reaction['voted']) {
                $voters[$proposalId][] = $name;
            }
            if (true === $reaction['owns']) {
                $owners[$proposalId][] = $name;
            }
        }

        $result = [];
        foreach ($rows as $row) {
            $id = is_string($row['id']) ? $row['id'] : '';
            $decoded = is_string($row['platforms']) ? json_decode($row['platforms'], true) : null;
            $result[] = [
                'id' => $id,
                'igdbId' => is_numeric($row['igdb_id']) ? (int) $row['igdb_id'] : 0,
                'name' => is_string($row['name']) ? $row['name'] : '',
                'platforms' => is_array($decoded) ? array_values(array_filter($decoded, is_string(...))) : [],
                'maxPlayersOnline' => is_numeric($row['max_players_online']) ? (int) $row['max_players_online'] : null,
                'maxPlayersOffline' => is_numeric($row['max_players_offline']) ? (int) $row['max_players_offline'] : null,
                'proposedAt' => is_string($row['proposed_at']) ? new \DateTimeImmutable($row['proposed_at'])->format(\DateTimeInterface::ATOM) : '',
                'authorName' => is_string($row['author_name']) && '' !== $row['author_name'] ? $row['author_name'] : 'Un membre',
                'selectedRank' => is_numeric($row['selected_rank']) ? (int) $row['selected_rank'] : null,
                'removed' => null !== $row['removed_by_admin_at'],
                'removalReason' => is_string($row['removal_reason']) ? $row['removal_reason'] : null,
                'voters' => $voters[$id] ?? [],
                'owners' => $owners[$id] ?? [],
            ];
        }

        return $result;
    }
}
