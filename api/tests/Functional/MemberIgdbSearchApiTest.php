<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\GameSelection\Infrastructure\Double\StubIgdbHttpClient;

/** Story 57.2: any signed-in member searches IGDB, to propose a game for an evening. */
final class MemberIgdbSearchApiTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        StubIgdbHttpClient::reset();

        parent::setUp();
    }

    public function testAGuestCannotSearch(): void
    {
        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=lockdown');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAMemberGetsTheGamesWithTheirPlayerCounts(): void
    {
        $this->loginAs($this->createUser('member@example.org'));

        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=lockdown');

        self::assertResponseIsSuccessful();
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);
        self::assertIsArray($data[0]);
        self::assertSame(250616, $data[0]['igdbId']);
        self::assertSame(8, $data[0]['maxPlayersOnline']);
        self::assertSame(['PC (Microsoft Windows)'], $data[0]['platforms']);
        self::assertIsArray($data[1]);
        self::assertNull($data[1]['maxPlayersOnline']);
    }

    public function testATooShortQueryIsRefused(): void
    {
        $this->loginAs($this->createUser('member@example.org'));

        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=%20a%20');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('igdb_query_too_short', $this->errorCode());
    }

    public function testARepeatedSearchIsServedFromTheCache(): void
    {
        $this->client->disableReboot();
        $this->loginAs($this->createUser('member@example.org'));

        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=Lockdown');
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=%20lockdown%20');
        self::assertResponseIsSuccessful();

        self::assertSame(1, StubIgdbHttpClient::$gameCardSearches);
    }

    public function testTooManySearchesAreLimited(): void
    {
        $this->client->disableReboot();
        $this->loginAs($this->createUser('member@example.org'));

        for ($i = 0; $i < 20; ++$i) {
            $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=game'.$i);
            self::assertResponseIsSuccessful();
        }
        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=one+more');

        self::assertResponseStatusCodeSame(429);
        self::assertSame('igdb_search_limited', $this->errorCode());
    }

    public function testAnIgdbFailureIsReadable(): void
    {
        StubIgdbHttpClient::$searchFails = true;
        $this->loginAs($this->createUser('member@example.org'));

        $this->client->jsonRequest('GET', '/api/v1/igdb/search?q=lockdown');

        self::assertResponseStatusCodeSame(502);
        self::assertSame('igdb_unavailable', $this->errorCode());
    }

    private function errorCode(): mixed
    {
        $error = $this->decodedJsonResponse()['error'] ?? null;
        self::assertIsArray($error);

        return $error['code'] ?? null;
    }
}
