<?php

declare(strict_types=1);

namespace App\Community\Application\Query;

use App\Shared\Application\Exception\NotFoundException;

/**
 * Story 51.9: the admin groups of members for the admin screens.
 *
 * @phpstan-import-type MemberGroupSummary from AdminMemberGroupQueryInterface
 * @phpstan-import-type MemberGroupView from AdminMemberGroupQueryInterface
 */
final readonly class AdminMemberGroupQuery
{
    public function __construct(private AdminMemberGroupQueryInterface $query)
    {
    }

    /** @return list<MemberGroupSummary> */
    public function groups(): array
    {
        return $this->query->groups();
    }

    /**
     * @return MemberGroupView
     *
     * @throws NotFoundException when the group does not exist
     */
    public function group(string $groupId): array
    {
        return $this->query->group($groupId) ?? throw new NotFoundException('Groupe introuvable.', 'member_group_not_found');
    }
}
