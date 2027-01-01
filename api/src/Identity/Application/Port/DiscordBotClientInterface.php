<?php

declare(strict_types=1);

namespace App\Identity\Application\Port;

use App\Identity\Application\Exception\DiscordRequestRefusedException;

interface DiscordBotClientInterface
{
    /**
     * @throws DiscordRequestRefusedException when Discord refuses for good (401, 403, 404)
     * @throws \RuntimeException              on any other failure, worth a retry
     */
    public function assignRole(string $guildId, string $discordUserId, string $roleId): void;

    /**
     * @throws DiscordRequestRefusedException when Discord refuses for good (401, 403, 404)
     * @throws \RuntimeException              on any other failure, worth a retry
     */
    public function removeRole(string $guildId, string $discordUserId, string $roleId): void;

    /** @return array<string, mixed> */
    public function fetchGuildInfo(string $guildId): array;
}
