<?php

declare(strict_types=1);

namespace App\Community\Application\Query;

/**
 * Story 51.9: the admin groups of members as the admin screens show them. Dates are ISO 8601. The member count and
 * the member list hold every account in the group, banned ones included (flagged): the admin sees who is in it, the
 * survey audience leaves the banned out.
 *
 * @phpstan-type MemberGroupSummary array{id: string, name: string, description: string|null, memberCount: int, createdAt: string, updatedAt: string}
 * @phpstan-type MemberGroupMemberView array{userId: string, displayName: string, slug: string|null, banned: bool, addedAt: string}
 * @phpstan-type MemberGroupView array{id: string, name: string, description: string|null, memberCount: int, createdAt: string, updatedAt: string, members: list<MemberGroupMemberView>}
 */
interface AdminMemberGroupQueryInterface
{
    /**
     * By name.
     *
     * @return list<MemberGroupSummary>
     */
    public function groups(): array;

    /**
     * Members by display name; null when the group does not exist.
     *
     * @return MemberGroupView|null
     */
    public function group(string $groupId): ?array;
}
