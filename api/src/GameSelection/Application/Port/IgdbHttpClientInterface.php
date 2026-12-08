<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Port;

use App\GameSelection\Application\Support\IgdbGameCard;

interface IgdbHttpClientInterface
{
    /**
     * @return list<array{igdbId: int, name: string, slug: string, summary: string|null, coverUrl: string|null}>
     */
    public function searchGames(string $query, int $limit = 10, int $offset = 0): array;

    /**
     * Resolve the Steam appid for an IGDB game via the external_games endpoint
     * (Steam category), or null when IGDB has no Steam entry for that game.
     */
    public function fetchSteamAppId(int $igdbId): ?int;

    /**
     * Resolve the platforms an IGDB game released on (raw IGDB platforms), or [] when none.
     *
     * @return list<array{id: int, name: string}>
     */
    public function fetchPlatforms(int $igdbId): array;

    /**
     * Story 57.2: search with the platforms and the player counts, in one IGDB request, for a member proposing a
     * game for an evening.
     *
     * @return list<IgdbGameCard>
     */
    public function searchGameCards(string $query, int $limit): array;

    /**
     * Story 57.2: one game by its IGDB id, read again on the server rather than trusted from the client; null when
     * IGDB does not know it.
     */
    public function fetchGameCard(int $igdbId): ?IgdbGameCard;
}
