<?php

declare(strict_types=1);

namespace App\Tests\Unit\GameSelection;

use App\GameSelection\Infrastructure\Http\IgdbHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/** Story 57.2: the game cards a member proposes from, read from IGDB in one request. */
final class IgdbHttpClientTest extends TestCase
{
    public function testAGameCardTakesTheLargestPlayerCountOfItsModes(): void
    {
        $card = IgdbHttpClient::gameCard([
            'id' => 250616,
            'name' => 'Lockdown Protocol',
            'slug' => 'lockdown-protocol',
            'cover' => ['image_id' => 'co8x1y'],
            'platforms' => [['id' => 6, 'name' => 'PC (Microsoft Windows)'], ['id' => 6, 'name' => 'PC (Microsoft Windows)']],
            'multiplayer_modes' => [
                ['onlinemax' => 6, 'offlinemax' => 0],
                ['onlinecoopmax' => 8, 'offlinecoopmax' => 2],
            ],
        ]);

        self::assertNotNull($card);
        self::assertSame(250616, $card->igdbId);
        self::assertSame('https://images.igdb.com/igdb/image/upload/t_cover_big/co8x1y.jpg', $card->coverUrl);
        self::assertSame(['PC (Microsoft Windows)'], $card->platforms);
        self::assertSame(8, $card->maxPlayersOnline);
        self::assertSame(2, $card->maxPlayersOffline);
    }

    public function testAGameWithoutMultiplayerModesHasUnknownPlayerCounts(): void
    {
        $card = IgdbHttpClient::gameCard(['id' => 1234, 'name' => 'Hollow Knight']);

        self::assertNotNull($card);
        self::assertNull($card->maxPlayersOnline);
        self::assertNull($card->maxPlayersOffline);
        self::assertNull($card->coverUrl);
        self::assertSame([], $card->platforms);
    }

    public function testARowWithoutIdOrNameIsNoCard(): void
    {
        self::assertNull(IgdbHttpClient::gameCard(['name' => 'No id']));
        self::assertNull(IgdbHttpClient::gameCard(['id' => 3, 'name' => '']));
    }

    public function testASearchAsksForTheCardFieldsInOneRequestAndEscapesTheQuery(): void
    {
        $bodies = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$bodies): JsonMockResponse {
            if (str_contains($url, 'id.twitch.tv')) {
                return new JsonMockResponse(['access_token' => 'token', 'expires_in' => 3600]);
            }
            $body = $options['body'] ?? '';
            $bodies[] = is_string($body) ? $body : '';

            return new JsonMockResponse([['id' => 250616, 'name' => 'Lockdown Protocol', 'multiplayer_modes' => [['onlinemax' => 8]]], ['name' => 'no id']]);
        });
        $client = new IgdbHttpClient($http, new ArrayAdapter(), 'client', 'secret');

        $cards = $client->searchGameCards('lockdown "protocol\\', 10);

        self::assertCount(1, $cards);
        self::assertSame(8, $cards[0]->maxPlayersOnline);
        self::assertCount(1, $bodies);
        self::assertStringContainsString('multiplayer_modes.onlinemax', $bodies[0]);
        self::assertStringContainsString('search "lockdown \\"protocol"; limit 10;', $bodies[0]);
    }

    public function testFetchingAnUnknownGameGivesNull(): void
    {
        $http = new MockHttpClient(static fn (string $method, string $url): JsonMockResponse => str_contains($url, 'id.twitch.tv')
            ? new JsonMockResponse(['access_token' => 'token', 'expires_in' => 3600])
            : new JsonMockResponse([]));
        $client = new IgdbHttpClient($http, new ArrayAdapter(), 'client', 'secret');

        self::assertNull($client->fetchGameCard(999));
    }
}
