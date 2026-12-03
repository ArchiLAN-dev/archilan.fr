<?php

declare(strict_types=1);

namespace App\Community\Domain\Repository;

use App\Community\Domain\Entity\MemberGroup;
use App\Community\Domain\Entity\MemberGroupMember;

/** Story 51.9: the admin groups of members and who is in them. */
interface MemberGroupRepositoryInterface
{
    public function find(string $groupId): ?MemberGroup;

    /** Whether another group than `$exceptId` has this name, whatever its case. */
    public function nameTaken(string $name, ?string $exceptId): bool;

    public function findMember(string $groupId, string $userId): ?MemberGroupMember;

    public function save(MemberGroup $group): void;

    public function saveMember(MemberGroupMember $member): void;

    public function removeMember(MemberGroupMember $member): void;

    /** The group and everyone in it. */
    public function remove(MemberGroup $group): void;
}
