<?php

declare(strict_types=1);

namespace App\Community\Infrastructure\Doctrine;

use App\Community\Domain\Entity\MemberGroup;
use App\Community\Domain\Entity\MemberGroupMember;
use App\Community\Domain\Repository\MemberGroupRepositoryInterface;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineMemberGroupRepository implements MemberGroupRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Connection $connection,
    ) {
    }

    public function find(string $groupId): ?MemberGroup
    {
        return $this->entityManager->find(MemberGroup::class, $groupId);
    }

    public function nameTaken(string $name, ?string $exceptId): bool
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->select('1')
            ->from('member_group', 'g')
            ->where('LOWER(g.name) = LOWER(:name)')
            ->setParameter('name', trim($name));
        if (null !== $exceptId) {
            $qb->andWhere($qb->expr()->neq('g.id', ':except'))->setParameter('except', $exceptId);
        }

        return false !== $qb->setMaxResults(1)->executeQuery()->fetchOne();
    }

    public function findMember(string $groupId, string $userId): ?MemberGroupMember
    {
        return $this->entityManager->find(MemberGroupMember::class, ['groupId' => $groupId, 'userId' => $userId]);
    }

    public function save(MemberGroup $group): void
    {
        $this->entityManager->persist($group);
        $this->entityManager->flush();
    }

    public function saveMember(MemberGroupMember $member): void
    {
        $this->entityManager->persist($member);
        $this->entityManager->flush();
    }

    public function removeMember(MemberGroupMember $member): void
    {
        $this->entityManager->remove($member);
        $this->entityManager->flush();
    }

    public function remove(MemberGroup $group): void
    {
        foreach ($this->entityManager->getRepository(MemberGroupMember::class)->findBy(['groupId' => $group->getId()]) as $member) {
            $this->entityManager->remove($member);
        }
        $this->entityManager->remove($group);
        $this->entityManager->flush();
    }
}
