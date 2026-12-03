<?php

declare(strict_types=1);

namespace App\Community\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Story 51.9: a member in an admin group ({@see MemberGroup}), once.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_group_member')]
#[ORM\Index(name: 'idx_member_group_member_user', columns: ['user_id'])]
final class MemberGroupMember
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'group_id', type: 'string', length: 32)]
        private string $groupId,
        #[ORM\Id]
        #[ORM\Column(name: 'user_id', type: 'string', length: 32)]
        private string $userId,
        #[ORM\Column(name: 'added_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $addedAt,
    ) {
    }

    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getAddedAt(): \DateTimeImmutable
    {
        return $this->addedAt;
    }
}
