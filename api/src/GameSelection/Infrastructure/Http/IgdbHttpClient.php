<?php

declare(strict_types=1);

namespace App\GameSelection\Infrastructure\Http;

use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\GameSelection\Application\Support\IgdbGameCard;
use App\GameSelection\Infrastructure\Exception\IgdbAuthException;
use App\GameSelection\Infrastructure\Exception\IgdbSearchException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class IgdbHttpClient implements IgdbHttpClientInterface
{
    /** Story 57.2: what a game card needs, in one request (expanded fields, not one request per game). */
    private const string GAME_CARD_FIELDS = 'fields id,name,slug,cover.image_id,platforms.name,'
        .'multiplayer_modes.onlinemax,multiplayer_modes.onlinecoopmax,multiplayer_modes.offlinemax,multiplayer_modes.offlinecoopmax;';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private string $clientId,
        private string $clientSecret,
    ) {
    }

    public function searchGames(string $query, int $limit = 10, int $offset = 0): array
    {
        $token = $this->getAccessToken();

        $body = sprintf(
            'fields id,name,slug,summary,cover.image_id; search "%s"; limit %d; offset %d;',
            str_replace('"', '\\"', $query),
            $limit,
            $offset,
        );

        $response = $this->httpClient->request('POST', 'https://api.igdb.com/v4/games', [
            'headers' => [
                'Client-ID' => $this->clientId,
                'Authorization' => 'Bearer '.$token,
            ],
            'body' => $body,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new IgdbSearchException('IGDB search failed with status '.$response->getStatusCode());
        }

        /** @var list<array<string, mixed>> $data */
        $data = $response->toArray();

        return array_map(function (array $game): array {
            $coverRaw = isset($game['cover']) && is_array($game['cover']) ? $game['cover'] : null;
            $cover = null;
            if (null !== $coverRaw) {
                $cover = [];
                foreach ($coverRaw as $k => $v) {
                    if (is_string($k)) {
                        $cover[$k] = $v;
                    }
                }
            }
            $idRaw = $game['id'] ?? 0;
            $nameRaw = $game['name'] ?? '';
            $slugRaw = $game['slug'] ?? '';

            return [
                'igdbId' => is_int($idRaw) ? $idRaw : 0,
                'name' => is_string($nameRaw) ? $nameRaw : '',
                'slug' => is_string($slugRaw) ? $slugRaw : '',
                'summary' => isset($game['summary']) && is_string($game['summary']) ? $game['summary'] : null,
                'coverUrl' => $this->coverUrl($cover),
            ];
        }, $data);
    }

    public function fetchSteamAppId(int $igdbId): ?int
    {
        $token = $this->getAccessToken();

        // external_game_source = 1 is Steam; uid is the Steam appid (a numeric string).
        // (IGDB deprecated the older `category` field, which now returns null.)
        $body = sprintf('fields uid; where game = %d & external_game_source = 1; limit 1;', $igdbId);

        $response = $this->httpClient->request('POST', 'https://api.igdb.com/v4/external_games', [
            'headers' => [
                'Client-ID' => $this->clientId,
                'Authorization' => 'Bearer '.$token,
            ],
            'body' => $body,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new IgdbSearchException('IGDB external_games failed with status '.$response->getStatusCode());
        }

        /** @var list<array<string, mixed>> $data */
        $data = $response->toArray();

        if ([] === $data) {
            return null;
        }

        $uid = $data[0]['uid'] ?? null;

        if (is_string($uid) && 1 === preg_match('/^\d+$/', $uid)) {
            return (int) $uid;
        }

        if (is_int($uid)) {
            return $uid;
        }

        return null;
    }

    public function fetchPlatforms(int $igdbId): array
    {
        $token = $this->getAccessToken();

        $body = sprintf('fields platforms.name; where id = %d; limit 1;', $igdbId);

        $response = $this->httpClient->request('POST', 'https://api.igdb.com/v4/games', [
            'headers' => [
                'Client-ID' => $this->clientId,
                'Authorization' => 'Bearer '.$token,
            ],
            'body' => $body,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new IgdbSearchException('IGDB games (platforms) failed with status '.$response->getStatusCode());
        }

        /** @var list<array<string, mixed>> $data */
        $data = $response->toArray();

        if ([] === $data) {
            return [];
        }

        $platforms = $data[0]['platforms'] ?? null;
        if (!is_array($platforms)) {
            return [];
        }

        $result = [];
        foreach ($platforms as $platform) {
            if (!is_array($platform)) {
                continue;
            }
            $id = $platform['id'] ?? null;
            $name = $platform['name'] ?? null;
            if (is_int($id) && is_string($name) && '' !== $name) {
                $result[] = ['id' => $id, 'name' => $name];
            }
        }

        return $result;
    }

    public function searchGameCards(string $query, int $limit): array
    {
        // A backslash would escape the closing quote of the IGDB query: drop it, escape the quotes.
        $search = str_replace(['\\', '"'], ['', '\\"'], $query);
        $rows = $this->postGames(sprintf('%s search "%s"; limit %d;', self::GAME_CARD_FIELDS, $search, $limit), 'search');

        $cards = [];
        foreach ($rows as $row) {
            $card = self::gameCard($row);
            if (null !== $card) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    public function fetchGameCard(int $igdbId): ?IgdbGameCard
    {
        $rows = $this->postGames(sprintf('%s where id = %d; limit 1;', self::GAME_CARD_FIELDS, $igdbId), 'game card');

        return [] === $rows ? null : self::gameCard($rows[0]);
    }

    /**
     * Story 57.2: a raw IGDB game as a card; null without an id or a name. The player counts are the largest of the
     * game's multiplayer modes (one per platform), co-op included; null when IGDB lists none.
     *
     * @param array<mixed> $game
     */
    public static function gameCard(array $game): ?IgdbGameCard
    {
        $id = $game['id'] ?? null;
        $name = $game['name'] ?? null;
        if (!is_int($id) || $id <= 0 || !is_string($name) || '' === $name) {
            return null;
        }
        $slug = $game['slug'] ?? null;
        $cover = $game['cover'] ?? null;
        $imageId = is_array($cover) ? ($cover['image_id'] ?? null) : null;

        $platforms = [];
        foreach (is_array($game['platforms'] ?? null) ? $game['platforms'] : [] as $platform) {
            $platformName = is_array($platform) ? ($platform['name'] ?? null) : null;
            if (is_string($platformName) && '' !== $platformName && !in_array($platformName, $platforms, true)) {
                $platforms[] = $platformName;
            }
        }

        $modes = is_array($game['multiplayer_modes'] ?? null) ? $game['multiplayer_modes'] : [];

        return new IgdbGameCard(
            $id,
            $name,
            is_string($slug) ? $slug : '',
            is_string($imageId) && '' !== $imageId ? sprintf('https://images.igdb.com/igdb/image/upload/t_cover_big/%s.jpg', $imageId) : null,
            $platforms,
            self::maxPlayers($modes, ['onlinemax', 'onlinecoopmax']),
            self::maxPlayers($modes, ['offlinemax', 'offlinecoopmax']),
        );
    }

    /**
     * @param array<mixed> $modes
     * @param list<string> $keys
     */
    private static function maxPlayers(array $modes, array $keys): ?int
    {
        $max = null;
        foreach ($modes as $mode) {
            if (!is_array($mode)) {
                continue;
            }
            foreach ($keys as $key) {
                $value = $mode[$key] ?? null;
                if (is_int($value) && $value > 0 && (null === $max || $value > $max)) {
                    $max = $value;
                }
            }
        }

        return $max;
    }

    /**
     * @return list<array<mixed>>
     */
    private function postGames(string $body, string $what): array
    {
        $response = $this->httpClient->request('POST', 'https://api.igdb.com/v4/games', [
            'headers' => [
                'Client-ID' => $this->clientId,
                'Authorization' => 'Bearer '.$this->getAccessToken(),
            ],
            'body' => $body,
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new IgdbSearchException(sprintf('IGDB %s failed with status %d', $what, $response->getStatusCode()));
        }

        $rows = [];
        foreach ($response->toArray() as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function getAccessToken(): string
    {
        return $this->cache->get('igdb.access_token', function (ItemInterface $item): string {
            $response = $this->httpClient->request('POST', 'https://id.twitch.tv/oauth2/token', [
                'body' => [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'grant_type' => 'client_credentials',
                ],
            ]);

            if ($response->getStatusCode() >= 400) {
                throw new IgdbAuthException('IGDB auth failed with status '.$response->getStatusCode());
            }

            $data = $response->toArray();
            $expiresInRaw = $data['expires_in'] ?? 3600;
            $expiresIn = is_int($expiresInRaw) || is_float($expiresInRaw) || is_string($expiresInRaw) ? (int) $expiresInRaw : 3600;

            $item->expiresAfter((int) ($expiresIn * 0.9));

            $accessToken = $data['access_token'] ?? '';

            return is_string($accessToken) ? $accessToken : '';
        });
    }

    /**
     * @param array<string, mixed>|null $cover
     */
    private function coverUrl(?array $cover): ?string
    {
        if (null === $cover) {
            return null;
        }

        $imageId = $cover['image_id'] ?? null;

        if (!is_string($imageId) || '' === $imageId) {
            return null;
        }

        return sprintf('https://images.igdb.com/igdb/image/upload/t_cover_big/%s.jpg', $imageId);
    }
}
