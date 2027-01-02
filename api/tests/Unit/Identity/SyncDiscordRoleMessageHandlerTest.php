<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Application\Exception\DiscordRequestRefusedException;
use App\Identity\Application\Handler\SyncDiscordRoleMessageHandler;
use App\Identity\Application\Message\SyncDiscordRoleMessage;
use App\Identity\Application\Port\DiscordBotClientInterface;
use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\Membership\Application\Query\ActiveMembershipQueryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class SyncDiscordRoleMessageHandlerTest extends TestCase
{
    private const string GUILD_ID = 'guild-123';
    private const string DISCORD_USER_ID = 'discord-456';
    private const string USER_ID = 'uuid-789';
    private const string ROLE_ADMIN = 'role-admin';
    private const string ROLE_MEMBER = 'role-member';

    private function makeHandler(
        DiscordBotClientInterface $client,
        ?User $user = null,
        bool $hasActiveMembership = false,
        string $roleIdAdmin = self::ROLE_ADMIN,
        string $roleIdMember = self::ROLE_MEMBER,
    ): SyncDiscordRoleMessageHandler {
        $userRepo = self::createStub(UserRepositoryInterface::class);
        $userRepo->method('findById')->willReturn($user);

        $membershipQuery = self::createStub(ActiveMembershipQueryInterface::class);
        $membershipQuery->method('hasActiveMembership')->willReturn($hasActiveMembership);

        return new SyncDiscordRoleMessageHandler(
            $client,
            $userRepo,
            $membershipQuery,
            new NullLogger(),
            new MockClock(),
            self::GUILD_ID,
            $roleIdAdmin,
            $roleIdMember,
        );
    }

    public function testRemoveAllRemovesBothManagedRolesAndNeverAssigns(): void
    {
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::never())->method('assignRole');
        $client->expects(self::exactly(2))
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::anything());

        $handler = $this->makeHandler($client);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, [], removeAll: true));
    }

    public function testMemberOnlyAssignsMemberAndRemovesAdmin(): void
    {
        $user = $this->makeLinkedUser(['ROLE_MEMBER']);
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::once())
            ->method('assignRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_MEMBER);

        $client->expects(self::once())
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_ADMIN);

        $handler = $this->makeHandler($client, $user, hasActiveMembership: true);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_MEMBER']));
    }

    public function testAnExpiredMembershipLosesTheMemberDiscordRoleDespiteTheStaleRole(): void
    {
        $user = $this->makeLinkedUser(['ROLE_MEMBER']);
        $client = $this->createMock(DiscordBotClientInterface::class);
        $client->expects(self::never())->method('assignRole');
        $client->expects(self::exactly(2))->method('removeRole');

        ($this->makeHandler($client, $user, hasActiveMembership: false))(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_MEMBER']));
    }

    public function testActiveMembershipWithoutRoleMemberStillGetsMemberDiscordRole(): void
    {
        $user = $this->makeLinkedUser(['ROLE_USER']);
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::once())
            ->method('assignRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_MEMBER);

        $client->expects(self::once())
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_ADMIN);

        $handler = $this->makeHandler($client, $user, hasActiveMembership: true);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_USER']));
    }

    public function testAdminOnlyAssignsAdminAndRemovesMember(): void
    {
        $user = $this->makeLinkedUser(['ROLE_ADMIN']);
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::once())
            ->method('assignRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_ADMIN);

        $client->expects(self::once())
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_MEMBER);

        $handler = $this->makeHandler($client, $user);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_ADMIN']));
    }

    public function testAdminAndMemberAssignsBothDiscordRolesIndependently(): void
    {
        $user = $this->makeLinkedUser(['ROLE_ADMIN', 'ROLE_MEMBER']);
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::exactly(2))
            ->method('assignRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::logicalOr(
                self::equalTo(self::ROLE_ADMIN),
                self::equalTo(self::ROLE_MEMBER),
            ));

        $client->expects(self::never())->method('removeRole');

        $handler = $this->makeHandler($client, $user, hasActiveMembership: true);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_ADMIN', 'ROLE_MEMBER']));
    }

    public function testUserWithNoManagedRolesAndNoMembershipRemovesBoth(): void
    {
        $user = $this->makeLinkedUser(['ROLE_USER']);
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::never())->method('assignRole');
        $client->expects(self::exactly(2))
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::logicalOr(
                self::equalTo(self::ROLE_ADMIN),
                self::equalTo(self::ROLE_MEMBER),
            ));

        $handler = $this->makeHandler($client, $user);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_USER']));
    }

    public function testStaleMessageForDifferentCurrentDiscordIdIsSkipped(): void
    {
        $user = $this->makeLinkedUser(['ROLE_MEMBER'], 'new-discord-id');
        $client = $this->createMock(DiscordBotClientInterface::class);

        $client->expects(self::never())->method('assignRole');
        $client->expects(self::never())->method('removeRole');

        $handler = $this->makeHandler($client, $user);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, ['ROLE_ADMIN']));
    }

    public function testEmptyRoleIdIsSkippedSilently(): void
    {
        $client = $this->createMock(DiscordBotClientInterface::class);

        // roleIdAdmin is empty → only ROLE_MEMBER is processed (removed)
        $client->expects(self::once())
            ->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_MEMBER);

        $handler = $this->makeHandler($client, roleIdAdmin: '');
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, [], removeAll: true));
    }

    public function testARefusalForGoodIsRecordedWithoutARetry(): void
    {
        // Story 33.35: a 403 (the role above the bot's) would be refused again on every retry.
        $client = self::createStub(DiscordBotClientInterface::class);
        $client->method('removeRole')->willThrowException(new DiscordRequestRefusedException(403, 'remove Discord role'));
        $user = $this->makeLinkedUser([]);

        $handler = $this->makeHandler($client, $user);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, []));

        self::assertSame('Discord Bot API failed to remove Discord role: expected 204, got 403.', $user->getDiscordSyncError());
    }

    public function testARefusalOnOneRoleStillSyncsTheOther(): void
    {
        // Story 33.35 review: the admin role above the bot's used to stop the member role for good.
        $client = $this->createMock(DiscordBotClientInterface::class);
        $client->expects(self::once())->method('removeRole')
            ->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_ADMIN)
            ->willThrowException(new DiscordRequestRefusedException(403, 'remove Discord role'));
        $client->expects(self::once())->method('assignRole')->with(self::GUILD_ID, self::DISCORD_USER_ID, self::ROLE_MEMBER);
        $user = $this->makeLinkedUser([]);

        $handler = $this->makeHandler($client, $user, hasActiveMembership: true);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, []));

        self::assertStringContainsString('got 403', (string) $user->getDiscordSyncError());
    }

    public function testARefusalOnUnlinkStillRemovesTheOtherRole(): void
    {
        $removed = [];
        $client = self::createStub(DiscordBotClientInterface::class);
        $client->method('removeRole')->willReturnCallback(static function (string $guild, string $member, string $role) use (&$removed): void {
            $removed[] = $role;
            if (self::ROLE_ADMIN === $role) {
                throw new DiscordRequestRefusedException(403, 'remove Discord role');
            }
        });

        $handler = $this->makeHandler($client);
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, [], removeAll: true));

        self::assertSame([self::ROLE_ADMIN, self::ROLE_MEMBER], $removed);
    }

    public function testDigitRoleIdsReachTheClientAsStrings(): void
    {
        // Discord role ids are digit strings, which PHP turns into int array keys.
        $client = $this->createMock(DiscordBotClientInterface::class);
        $client->expects(self::once())->method('assignRole')->with(self::GUILD_ID, self::DISCORD_USER_ID, '1234567890123456789');
        $client->expects(self::once())->method('removeRole')->with(self::GUILD_ID, self::DISCORD_USER_ID, '987654321098765432');

        $handler = $this->makeHandler($client, $this->makeLinkedUser([]), true, '987654321098765432', '1234567890123456789');
        ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, []));
    }

    public function testAnyOtherFailureIsRecordedAndRethrownForTheRetries(): void
    {
        $client = self::createStub(DiscordBotClientInterface::class);
        $client->method('removeRole')->willThrowException(new \RuntimeException('Discord Bot API failed to remove Discord role: expected 204, got 502.'));
        $user = $this->makeLinkedUser([]);

        $handler = $this->makeHandler($client, $user);

        try {
            ($handler)(new SyncDiscordRoleMessage(self::USER_ID, self::DISCORD_USER_ID, []));
            self::fail('a transient failure must reach Messenger, which retries it');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('got 502', $e->getMessage());
        }
        self::assertStringContainsString('got 502', (string) $user->getDiscordSyncError());
    }

    /**
     * @param list<string> $roles
     */
    private function makeLinkedUser(array $roles, string $discordId = self::DISCORD_USER_ID): User
    {
        $user = new User(
            self::USER_ID,
            'test@example.com',
            'test@example.com',
            'Test User',
            'hash',
            $roles,
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
        );
        $user->linkDiscord($discordId, 'discord-user', new \DateTimeImmutable('2026-01-01T00:00:00Z'));

        return $user;
    }
}
