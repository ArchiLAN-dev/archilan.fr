<?php

declare(strict_types=1);

namespace App\Community\Infrastructure\Dbal;

use App\Community\Application\Query\AdminMemberGroupQueryInterface;
use Doctrine\DBAL\Connection;

/**
 * Story 51.9. A deleted account leaves the lists and the counts: it reaches no one and the admin cannot act on it.
 *
 * @phpstan-import-type MemberGroupSummary from AdminMemberGroupQueryInterface
 */
final readonly class DbalAdminMemberGroupQuery implements AdminMemberGroupQueryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function groups(): array
    {
        $rows = $this->summaries()
            ->orderBy('LOWER(g.name)')
            ->addOrderBy('g.id')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(self::summary(...), $rows);
    }

    public function group(string $groupId): ?array
    {
        $qb = $this->summaries();
        $row = $qb->where($qb->expr()->eq('g.id', ':group'))
            ->setParameter('group', $groupId)
            ->executeQuery()
            ->fetchAssociative();
        if (false === $row) {
            return null;
        }

        $qb = $this->connection->createQueryBuilder();
        $members = $qb->select('u.id', 'u.display_name', 'u.slug', 'u.banned_at', 'm.added_at')
            ->from('member_group_member', 'm')
            ->innerJoin('m', $this->connection->quoteSingleIdentifier('user'), 'u', 'u.id = m.user_id')
            ->where($qb->expr()->eq('m.group_id', ':group'))
            ->andWhere($qb->expr()->isNull('u.deleted_at'))
            ->setParameter('group', $groupId)
            ->orderBy('LOWER(u.display_name)')
            ->addOrderBy('u.id')
            ->executeQuery()
            ->fetchAllAssociative();

        return [
            ...self::summary($row),
            'members' => array_map(static fn (array $member): array => [
                'userId' => self::string($member['id']),
                'displayName' => self::string($member['display_name']),
                'slug' => is_string($member['slug']) ? $member['slug'] : null,
                'banned' => null !== $member['banned_at'],
                'addedAt' => self::date($member['added_at']),
            ], $members),
        ];
    }

    private function summaries(): \Doctrine\DBAL\Query\QueryBuilder
    {
        $count = $this->connection->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('member_group_member', 'mc')
            ->innerJoin('mc', $this->connection->quoteSingleIdentifier('user'), 'uc', 'uc.id = mc.user_id')
            ->where('mc.group_id = g.id')
            ->andWhere('uc.deleted_at IS NULL');

        return $this->connection->createQueryBuilder()
            ->select('g.id', 'g.name', 'g.description', 'g.created_at', 'g.updated_at')
            ->addSelect('('.$count->getSQL().') AS member_count')
            ->from('member_group', 'g');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return MemberGroupSummary
     */
    private static function summary(array $row): array
    {
        return [
            'id' => self::string($row['id']),
            'name' => self::string($row['name']),
            'description' => is_string($row['description']) ? $row['description'] : null,
            'memberCount' => is_numeric($row['member_count']) ? (int) $row['member_count'] : 0,
            'createdAt' => self::date($row['created_at']),
            'updatedAt' => self::date($row['updated_at']),
        ];
    }

    private static function date(mixed $value): string
    {
        return new \DateTimeImmutable(self::string($value))->format(\DateTimeInterface::ATOM);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
