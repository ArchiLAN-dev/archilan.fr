<?php

declare(strict_types=1);

namespace App\Membership\Infrastructure\Dbal;

use App\Membership\Application\Query\ActiveMembershipQueryInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

final readonly class DbalActiveMembershipQuery implements ActiveMembershipQueryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function hasActiveMembership(string $userId): bool
    {
        $qb = $this->active()->select('1');

        return false !== $qb
            ->andWhere($qb->expr()->eq('m.user_id', ':userId'))
            ->setParameter('userId', $userId)
            ->executeQuery()
            ->fetchOne();
    }

    public function activeMemberIds(array $userIds): array
    {
        if ([] === $userIds) {
            return [];
        }

        $qb = $this->active()->select('DISTINCT m.user_id');

        return self::ids($qb
            ->andWhere($qb->expr()->in('m.user_id', ':ids'))
            ->setParameter('ids', $userIds, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchFirstColumn());
    }

    public function allActiveMemberIds(): array
    {
        return self::ids($this->active()->select('DISTINCT m.user_id')->executeQuery()->fetchFirstColumn());
    }

    /** The one definition of an active membership: active status, not expired yet. The caller selects. */
    private function active(): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();

        return $qb
            ->from('memberships', 'm')
            ->where($qb->expr()->eq('m.status', ':status'))
            ->andWhere($qb->expr()->gte('m.expires_at', ':now'))
            ->setParameter('status', 'active')
            ->setParameter('now', new \DateTimeImmutable()->format(\DateTimeInterface::ATOM));
    }

    /**
     * @param list<mixed> $rows
     *
     * @return list<string>
     */
    private static function ids(array $rows): array
    {
        return array_values(array_filter($rows, is_string(...)));
    }
}
