<?php

declare(strict_types=1);

namespace App\Surveys\Application\Port;

/**
 * Story 51.9: the admin groups of members, as the surveys read them. The groups belong to the Community context;
 * a `group` survey only needs to know that its group exists and who is in it now.
 */
interface SurveyGroupMembershipInterface
{
    public function exists(string $groupId): bool;

    /** @return list<string> the accounts in the group now, in no particular order */
    public function memberIds(string $groupId): array;
}
