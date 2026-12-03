<?php

declare(strict_types=1);

namespace App\Community\Infrastructure\Dbal;

use App\Community\Application\Port\MemberGroupUsageInterface;
use Doctrine\DBAL\Connection;

/** Story 51.9: reads the surveys in the database, so the groups depend on no class of the Surveys context. */
final readonly class DbalMemberGroupUsage implements MemberGroupUsageInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function isAudienceOfPublishedSurvey(string $groupId): bool
    {
        $qb = $this->connection->createQueryBuilder();

        return false !== $qb->select('1')
            ->from('survey', 's')
            ->where($qb->expr()->eq('s.audience_group_id', ':group'))
            ->andWhere($qb->expr()->eq('s.status', ':published'))
            ->setParameter('group', $groupId)
            ->setParameter('published', 'published')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }
}
