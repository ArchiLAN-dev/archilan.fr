<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Http;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Application\Port\DiscordBotClientInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class DiscordBotClient implements DiscordBotClientInterface
{
    private const string BASE_URL = 'https://discord.com/api/v10';

    /** Story 33.35: statuses a retry cannot change (token, permission, unknown member or role). */
    private const array REFUSED_FOR_GOOD = [401, 403, 404];

    public function __construct(
        private string $botToken,
        private HttpClientInterface $httpClient,
    ) {
    }

    public function assignRole(string $guildId, string $discordUserId, string $roleId): void
    {
        $statusCode = $this->httpClient->request(
            'PUT',
            self::BASE_URL.'/guilds/'.$guildId.'/members/'.$discordUserId.'/roles/'.$roleId,
            ['headers' => $this->authHeaders()],
        )->getStatusCode();

        $this->assertNoContent($statusCode, 'assign Discord role');
    }

    public function removeRole(string $guildId, string $discordUserId, string $roleId): void
    {
        $statusCode = $this->httpClient->request(
            'DELETE',
            self::BASE_URL.'/guilds/'.$guildId.'/members/'.$discordUserId.'/roles/'.$roleId,
            ['headers' => $this->authHeaders()],
        )->getStatusCode();

        $this->assertNoContent($statusCode, 'remove Discord role');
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

    private function assertNoContent(int $statusCode, string $operation): void
    {
        if (204 === $statusCode) {
            return;
        }

        if (\in_array($statusCode, self::REFUSED_FOR_GOOD, true)) {
            throw new DiscordRequestRefusedException($statusCode, $operation);
        }

        throw new \RuntimeException(sprintf('Discord Bot API failed to %s: expected 204, got %d.', $operation, $statusCode));
    }
}
