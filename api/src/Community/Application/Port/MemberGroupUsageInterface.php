<?php

declare(strict_types=1);

namespace App\Community\Application\Port;

/**
 * Story 51.9: what else depends on an admin group. A published survey keeps the group it speaks to, so the group
 * cannot go away under it.
 */
interface MemberGroupUsageInterface
{
    public function isAudienceOfPublishedSurvey(string $groupId): bool;
}
