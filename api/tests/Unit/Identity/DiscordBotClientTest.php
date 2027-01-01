<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Infrastructure\Http\DiscordBotClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DiscordBotClientTest extends TestCase
{
    public function testAssignRoleAcceptsNoContentResponse(): void
    {
        $client = new DiscordBotClient(
            'bot-token',
            new MockHttpClient(new MockResponse('', ['http_code' => 204])),
        );

        $client->assignRole('guild-123', 'discord-456', 'role-member');

        self::addToAssertionCount(1);
    }

    public function testAssignRoleThrowsWhenDiscordDoesNotReturnNoContent(): void
    {
        $client = new DiscordBotClient(
            'bot-token',
            new MockHttpClient(new MockResponse('Forbidden', ['http_code' => 403])),
        );

        $this->expectException(DiscordRequestRefusedException::class);
        $this->expectExceptionMessage('expected 204, got 403');

        $client->assignRole('guild-123', 'discord-456', 'role-member');
    }

    public function testRemoveRoleThrowsWhenDiscordDoesNotReturnNoContent(): void
    {
        $client = new DiscordBotClient(
            'bot-token',
            new MockHttpClient(new MockResponse('{"message": "Unknown Member", "code": 10007}', ['http_code' => 404])),
        );

        $this->expectException(DiscordRequestRefusedException::class);
        $this->expectExceptionMessage('expected 204, got 404');

        $client->removeRole('guild-123', 'discord-456', 'role-member');
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function configurationFaults(): iterable
    {
        yield 'a rejected token' => [new MockResponse('{"message": "401: Unauthorized", "code": 0}', ['http_code' => 401])];
        yield 'an unknown role' => [new MockResponse('{"message": "Unknown Role", "code": 10011}', ['http_code' => 404])];
        yield 'an unknown server' => [new MockResponse('{"message": "Unknown Guild", "code": 10004}', ['http_code' => 404])];
        yield 'a 404 without a body' => [new MockResponse('Not found', ['http_code' => 404])];
    }

    #[DataProvider('configurationFaults')]
    public function testOurConfigurationFaultsStayPlainErrors(MockResponse $response): void
    {
        // Story 33.35 review: a bad token or role id breaks every member's sync; it must reach the error tracker.
        $client = new DiscordBotClient('bot-token', new MockHttpClient($response));

        try {
            $client->assignRole('guild-123', 'discord-456', 'role-member');
            self::fail('a configuration fault must throw');
        } catch (\RuntimeException $e) {
            self::assertNotInstanceOf(DiscordRequestRefusedException::class, $e);
        }
    }

    public function testATransientFailureIsNotARefusalForGood(): void
    {
        // Story 33.35: a 429 or a 5xx is worth the Messenger retries, unlike a 403 or a member gone.
        $client = new DiscordBotClient(
            'bot-token',
            new MockHttpClient(new MockResponse('Bad gateway', ['http_code' => 502])),
        );

        try {
            $client->removeRole('guild-123', 'discord-456', 'role-member');
            self::fail('a 502 must throw');
        } catch (\RuntimeException $e) {
            self::assertNotInstanceOf(DiscordRequestRefusedException::class, $e);
            self::assertStringContainsString('expected 204, got 502', $e->getMessage());
        }
    }
}
