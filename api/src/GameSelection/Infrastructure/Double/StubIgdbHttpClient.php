<?php

declare(strict_types=1);

namespace App\GameSelection\Infrastructure\Double;

use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\GameSelection\Application\Support\IgdbGameCard;
use App\GameSelection\Infrastructure\Exception\IgdbAuthException;
use App\GameSelection\Infrastructure\Exception\IgdbSearchException;

final class StubIgdbHttpClient implements IgdbHttpClientInterface
{
    public static bool $authFails = false;
    public static bool $searchFails = false;

    /** Story 57.2: how many card searches reached IGDB, to see the cache at work. */
    public static int $gameCardSearches = 0;

    /** @var array<int, int> map of IGDB id => Steam appid */
    public static array $steamAppIds = [1234 => 367520];

    /** @var array<int, list<array{id: int, name: string}>> map of IGDB id => platforms */
    public static array $platforms = [1234 => [['id' => 6, 'name' => 'PC (Microsoft Windows)']]];

    /** @var list<array{igdbId: int, name: string, slug: string, summary: string|null, coverUrl: string|null}> */
    public static array $results = [
        [
            'igdbId' => 1234,
            'name' => 'Hollow Knight',
            'slug' => 'hollow-knight',
            'summary' => 'A challenging 2D action adventure.',
            'coverUrl' => 'https://images.igdb.com/igdb/image/upload/t_cover_big/co1rgi.jpg',
        ],
    ];

    public static function reset(): void
    {
        self::$authFails = false;
        self::$searchFails = false;
        self::$gameCardSearches = 0;
        self::$steamAppIds = [1234 => 367520];
        self::$platforms = [1234 => [['id' => 6, 'name' => 'PC (Microsoft Windows)']]];
        self::$results = [
            [
                'igdbId' => 1234,
                'name' => 'Hollow Knight',
                'slug' => 'hollow-knight',
                'summary' => 'A challenging 2D action adventure.',
                'coverUrl' => 'https://images.igdb.com/igdb/image/upload/t_cover_big/co1rgi.jpg',
            ],
        ];
    }

    public function searchGames(string $query, int $limit = 10, int $offset = 0): array
    {
        if (self::$authFails) {
            throw new IgdbAuthException('Stubbed auth failure');
        }

        if (self::$searchFails) {
            throw new IgdbSearchException('Stubbed search failure');
        }

        return self::$results;
    }

    public function fetchSteamAppId(int $igdbId): ?int
    {
        if (self::$searchFails) {
            throw new IgdbSearchException('Stubbed search failure');
        }

        return self::$steamAppIds[$igdbId] ?? null;
    }

    public function fetchPlatforms(int $igdbId): array
    {
        if (self::$searchFails) {
            throw new IgdbSearchException('Stubbed search failure');
        }

        return self::$platforms[$igdbId] ?? [];
    }

    public function searchGameCards(string $query, int $limit): array
    {
        if (self::$authFails) {
            throw new IgdbAuthException('Stubbed auth failure');
        }

        if (self::$searchFails) {
            throw new IgdbSearchException('Stubbed search failure');
        }

        ++self::$gameCardSearches;

        return array_slice(self::gameCards(), 0, $limit);
    }

    public function fetchGameCard(int $igdbId): ?IgdbGameCard
    {
        if (self::$searchFails) {
            throw new IgdbSearchException('Stubbed search failure');
        }

        foreach (self::gameCards() as $card) {
            if ($card->igdbId === $igdbId) {
                return $card;
            }
        }

        return null;
    }

    /**
     * Story 57.2: Lockdown Protocol (online, 3 to 8 players) and a solo game IGDB lists no multiplayer mode for.
     *
     * @return list<IgdbGameCard>
     */
    private static function gameCards(): array
    {
        return [
            new IgdbGameCard(250616, 'Lockdown Protocol', 'lockdown-protocol', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co8x1y.jpg', ['PC (Microsoft Windows)'], 8, null),
            new IgdbGameCard(1234, 'Hollow Knight', 'hollow-knight', null, ['PC (Microsoft Windows)', 'Nintendo Switch'], null, null),
        ];
    }
}
