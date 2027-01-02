<?php

declare(strict_types=1);

namespace App\Identity\Application\Handler;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Application\Message\SyncDiscordRoleMessage;
use App\Identity\Application\Port\DiscordBotClientInterface;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\Membership\Application\Query\ActiveMembershipQueryInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SyncDiscordRoleMessageHandler
{
    public function __construct(
        private DiscordBotClientInterface $discordBotClient,
        private UserRepositoryInterface $userRepository,
        private ActiveMembershipQueryInterface $membershipQuery,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        private string $guildId,
        private string $roleIdAdmin,
        private string $roleIdMember,
    ) {
    }

    public function __invoke(SyncDiscordRoleMessage $message): void
    {
        $user = $this->userRepository->findById($message->userId);
        if (!$message->removeAll && !$user instanceof User) {
            $this->logger->warning('discord_bot.role_sync_skipped_user_missing', [
                'userId' => $message->userId,
                'discordUserId' => $message->discordUserId,
            ]);

            return;
        }

        if (!$message->removeAll && $user->getDiscordId() !== $message->discordUserId) {
            $this->logger->info('discord_bot.role_sync_skipped_stale_message', [
                'userId' => $message->userId,
                'messageDiscordUserId' => $message->discordUserId,
                'currentDiscordUserId' => $user->getDiscordId(),
            ]);

            return;
        }

        try {
            // Each role on its own (story 33.35 review): a refusal on one must not leave the other out of sync.
            $refusals = [];
            foreach ($this->wantedRoles($message, $user) as [$roleId, $shouldHave]) {
                try {
                    $this->syncRole($message->discordUserId, $roleId, $shouldHave);
                } catch (DiscordRequestRefusedException $e) {
                    $refusals[] = [$roleId, $e];
                }
            }

            if ([] === $refusals) {
                $this->logger->info('discord_bot.role_synced', [
                    'userId' => $message->userId,
                    'discordUserId' => $message->discordUserId,
                    'removeAll' => $message->removeAll,
                ]);

                if ($user instanceof User && $user->getDiscordId() === $message->discordUserId) {
                    $user->markDiscordSyncSuccess($this->clock->now());
                    $this->userRepository->save($user);
                }

                return;
            }

            // Story 33.35: a refusal for good (the role above the bot's, a server owner, a member gone) - recorded
            // on the account like any failure, but not retried: three more attempts would be refused the same way.
            foreach ($refusals as [$roleId, $refusal]) {
                $this->logger->warning('discord_bot.role_sync_refused', [
                    'userId' => $message->userId,
                    'discordUserId' => $message->discordUserId,
                    'roleId' => $roleId,
                    'statusCode' => $refusal->statusCode,
                    'error' => $refusal->getMessage(),
                ]);
            }

            if ($user instanceof User && $user->getDiscordId() === $message->discordUserId) {
                $user->markDiscordSyncFailure($refusals[0][1]->getMessage(), $this->clock->now());
                $this->userRepository->save($user);
            }
        } catch (\Throwable $e) {
            $this->logger->error('discord_bot.role_sync_failed', [
                'userId' => $message->userId,
                'discordUserId' => $message->discordUserId,
                'error' => $e->getMessage(),
            ]);

            if ($user instanceof User && $user->getDiscordId() === $message->discordUserId) {
                $user->markDiscordSyncFailure($e->getMessage(), $this->clock->now());
                $this->userRepository->save($user);
            }

            throw $e;
        }
    }

    /**
     * The configured roles and whether the member should hold each: none after an unlink, the live rights otherwise.
     * A list of pairs, not a map: Discord role ids are digit strings PHP would turn into int keys.
     *
     * @return list<array{string, bool}>
     */
    private function wantedRoles(SyncDiscordRoleMessage $message, ?User $user): array
    {
        $wanted = $message->removeAll
            ? [[$this->roleIdAdmin, false], [$this->roleIdMember, false]]
            : [
                [$this->roleIdAdmin, $user instanceof User && \in_array('ROLE_ADMIN', $user->getRoles(), true)],
                // The live membership decides: ROLE_MEMBER outlives it, and the sync that follows an expiry
                // would then keep the Discord role forever (story 50.3).
                [$this->roleIdMember, $this->membershipQuery->hasActiveMembership($message->userId)],
            ];

        return array_values(array_filter($wanted, static fn (array $role): bool => '' !== $role[0]));
    }

    private function syncRole(string $discordUserId, string $roleId, bool $shouldHave): void
    {
        if ('' === $roleId) {
            return;
        }

        if ($shouldHave) {
            $this->discordBotClient->assignRole($this->guildId, $discordUserId, $roleId);
        } else {
            $this->discordBotClient->removeRole($this->guildId, $discordUserId, $roleId);
        }
    }
}
