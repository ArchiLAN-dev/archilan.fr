<?php

declare(strict_types=1);

namespace App\GameSelection\Infrastructure\Adapter;

use App\GameSelection\Application\Port\IgdbSearchQuotaInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Story 57.2: the member's IGDB search allowance on Symfony's rate limiter (`igdb_member_search`, see
 * config/packages/rate_limiter.yaml). Only the searches that miss the cache count.
 */
final readonly class RateLimitedIgdbSearchQuota implements IgdbSearchQuotaInterface
{
    public function __construct(#[Target('igdb_member_search.limiter')] private RateLimiterFactoryInterface $igdbMemberSearchLimiter)
    {
    }

    public function consume(string $userId): bool
    {
        return $this->igdbMemberSearchLimiter->create('user-'.$userId)->consume()->isAccepted();
    }
}
