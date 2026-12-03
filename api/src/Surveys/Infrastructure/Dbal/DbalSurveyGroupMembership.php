<?php

declare(strict_types=1);

namespace App\Surveys\Infrastructure\Dbal;

use App\Surveys\Application\Port\SurveyGroupMembershipInterface;
use Doctrine\DBAL\Connection;

/**
 * Story 51.9: reads the admin groups of the Community context (`member_group`, `member_group_member`) in the
 * database, so the surveys depend on no class of that context.
 */
final readonly class DbalSurveyGroupMembership implements SurveyGroupMembershipInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function exists(string $groupId): bool
    {
        $qb = $this->connection->createQueryBuilder();

        return false !== $qb->select('1')
            ->from('member_group', 'g')
            ->where($qb->expr()->eq('g.id', ':group'))
            ->setParameter('group', $groupId)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }

    public function memberIds(string $groupId): array
    {
        $qb = $this->connection->createQueryBuilder();
        $ids = $qb->select('m.user_id')
            ->from('member_group_member', 'm')
            ->where($qb->expr()->eq('m.group_id', ':group'))
            ->setParameter('group', $groupId)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_filter($ids, is_string(...)));
    }
}
