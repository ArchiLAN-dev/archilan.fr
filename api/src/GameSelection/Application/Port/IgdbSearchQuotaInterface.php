<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Port;

/**
 * Story 57.2: a member's allowance of IGDB searches. IGDB answers about 4 requests per second for the whole site,
 * so one member typing fast must not spend it for everyone.
 */
interface IgdbSearchQuotaInterface
{
    /** True when the member may search once more (and counts that search). */
    public function consume(string $userId): bool;
}
