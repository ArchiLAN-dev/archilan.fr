<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Query;

use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\GameSelection\Application\Port\IgdbSearchQuotaInterface;
use App\GameSelection\Application\Support\IgdbGameCard;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Story 57.2: a member searches any game on IGDB (not only the Archipelago catalogue), to propose it for an evening.
 * Answers are cached by normalised query for a day; only a search that misses the cache counts against the member's
 * allowance and reaches IGDB.
 */
final readonly class MemberIgdbSearch
{
    public const int MIN_QUERY_LENGTH = 2;
    public const int MAX_QUERY_LENGTH = 100;
    public const int LIMIT = 10;
    private const int CACHE_SECONDS = 86400;

    public function __construct(
        private IgdbHttpClientInterface $igdb,
        private IgdbSearchQuotaInterface $quota,
        private CacheInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{status: MemberIgdbSearchStatus, games: list<array{igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null}>}
     */
    public function search(string $query, string $userId): array
    {
        $normalised = self::normalise($query);
        if (mb_strlen($normalised) < self::MIN_QUERY_LENGTH) {
            return ['status' => MemberIgdbSearchStatus::QueryTooShort, 'games' => []];
        }

        $limited = false;
        try {
            /** @var list<array{igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null}> $games */
            $games = $this->cache->get('igdb_search.'.hash('sha256', $normalised), function (ItemInterface $item) use ($normalised, $userId, &$limited): array {
                if (!$this->quota->consume($userId)) {
                    $limited = true;
                    // Thrown so that nothing is stored: the next search tries again.
                    throw new \RuntimeException('igdb search allowance spent');
                }
                $item->expiresAfter(self::CACHE_SECONDS);

                return array_map(
                    static fn (IgdbGameCard $card): array => $card->toArray(),
                    $this->igdb->searchGameCards($normalised, self::LIMIT),
                );
            });
        } catch (\Throwable $exception) {
            if ($limited) {
                return ['status' => MemberIgdbSearchStatus::Limited, 'games' => []];
            }
            $this->logger->warning('igdb.member_search_failed', ['error' => $exception->getMessage()]);

            return ['status' => MemberIgdbSearchStatus::Unavailable, 'games' => []];
        }

        return ['status' => MemberIgdbSearchStatus::Found, 'games' => $games];
    }

    /** Lower case, trimmed, inner runs of spaces made one, cut to the longest query we accept. */
    public static function normalise(string $query): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($query)) ?? trim($query);

        return mb_substr(mb_strtolower($collapsed), 0, self::MAX_QUERY_LENGTH);
    }
}
