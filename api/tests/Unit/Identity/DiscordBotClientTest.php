<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Infrastructure\Http\DiscordBotClient;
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
            new MockHttpClient(new MockResponse('Not found', ['http_code' => 404])),
        );

        $this->expectException(DiscordRequestRefusedException::class);
        $this->expectExceptionMessage('expected 204, got 404');

        $client->removeRole('guild-123', 'discord-456', 'role-member');
    }

    public function testATransientFailureIsNotARefusalForGood(): void
    {
        // Story 33.35: a 429 or a 5xx is worth the Messenger retries, unlike a 401/403/404.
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
