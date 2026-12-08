<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Support;

/**
 * Story 57.2: a game as IGDB knows it, for a member who proposes it for an evening (any game, not only the
 * Archipelago catalogue). The player counts are null when IGDB has no multiplayer mode for the game: unknown,
 * never a made-up figure.
 */
final readonly class IgdbGameCard
{
    /**
     * @param list<string> $platforms
     */
    public function __construct(
        public int $igdbId,
        public string $name,
        public string $slug,
        public ?string $coverUrl,
        public array $platforms,
        public ?int $maxPlayersOnline,
        public ?int $maxPlayersOffline,
    ) {
    }

    /**
     * @return array{igdbId: int, name: string, slug: string, coverUrl: string|null, platforms: list<string>, maxPlayersOnline: int|null, maxPlayersOffline: int|null}
     */
    public function toArray(): array
    {
        return [
            'igdbId' => $this->igdbId,
            'name' => $this->name,
            'slug' => $this->slug,
            'coverUrl' => $this->coverUrl,
            'platforms' => $this->platforms,
            'maxPlayersOnline' => $this->maxPlayersOnline,
            'maxPlayersOffline' => $this->maxPlayersOffline,
        ];
    }
}
