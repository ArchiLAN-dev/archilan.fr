<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Application\Port\DiscordBotClientInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class DiscordBotClient implements DiscordBotClientInterface
{
    private const string BASE_URL = 'https://discord.com/api/v10';

    /**
     * Discord's JSON error code for a member who left the server: the only 404 that is the member's doing. An unknown
     * role (10011) or server (10004) is our configuration, like a rejected token (401), and stays an error.
     */
    private const int UNKNOWN_MEMBER = 10007;

    public function __construct(
        private string $botToken,
        private HttpClientInterface $httpClient,
    ) {
    }

    public function assignRole(string $guildId, string $discordUserId, string $roleId): void
    {
        $response = $this->httpClient->request(
            'PUT',
            self::BASE_URL.'/guilds/'.$guildId.'/members/'.$discordUserId.'/roles/'.$roleId,
            ['headers' => $this->authHeaders()],
        );

        $this->assertNoContent($response, 'assign Discord role');
    }

    public function removeRole(string $guildId, string $discordUserId, string $roleId): void
    {
        $response = $this->httpClient->request(
            'DELETE',
            self::BASE_URL.'/guilds/'.$guildId.'/members/'.$discordUserId.'/roles/'.$roleId,
            ['headers' => $this->authHeaders()],
        );

        $this->assertNoContent($response, 'remove Discord role');
    }

    public function fetchGuildInfo(string $guildId): array
    {
        $response = $this->httpClient->request(
            'GET',
            self::BASE_URL.'/guilds/'.$guildId,
            ['headers' => $this->authHeaders(), 'query' => ['with_counts' => 'true']],
        );

        /** @var array<string, mixed> $data */
        $data = $response->toArray();

        return $data;
    }

    /** @return array<string, string> */
    private function authHeaders(): array
    {
        return ['Authorization' => 'Bot '.$this->botToken];
    }

    private function assertNoContent(ResponseInterface $response, string $operation): void
    {
        $statusCode = $response->getStatusCode();
        if (204 === $statusCode) {
            return;
        }

        // Story 33.35: refusals a retry cannot change and that are the member's doing - a role above the bot's or a
        // server owner (403), a member gone (404 Unknown Member).
        if (403 === $statusCode || (404 === $statusCode && self::UNKNOWN_MEMBER === $this->errorCode($response))) {
            throw new DiscordRequestRefusedException($statusCode, $operation);
        }

        throw new \RuntimeException(sprintf('Discord Bot API failed to %s: expected 204, got %d.', $operation, $statusCode));
    }

    private function errorCode(ResponseInterface $response): ?int
    {
        try {
            $code = $response->toArray(false)['code'] ?? null;
        } catch (\Throwable) {
            return null;
        }

        return \is_int($code) ? $code : null;
    }
}
