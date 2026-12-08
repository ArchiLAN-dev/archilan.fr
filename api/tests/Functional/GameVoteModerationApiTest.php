<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Events\Domain\Entity\Event;
use App\GameSelection\Infrastructure\Double\StubIgdbHttpClient;
use App\Identity\Domain\Entity\User;

/** Story 57.6: the admin's detailed view of the vote and its moderation. */
final class GameVoteModerationApiTest extends FunctionalTestCase
{
    private const int LOCKDOWN = 250616;
    private const int HOLLOW_KNIGHT = 1234;

    protected function setUp(): void
    {
        StubIgdbHttpClient::reset();

        parent::setUp();
    }

    public function testOnlyTheAdminsSeeTheNamesOfTheVoters(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org', 'Alice');
        $bob = $this->registrant($event, 'bob@example.org', 'Bob');
        $this->loginAs($alice);
        $lockdown = $this->propose($event, self::LOCKDOWN);
        $this->loginAs($bob);
        $this->client->jsonRequest('PUT', $this->proposalsUrl($event).'/'.$lockdown.'/vote', ['voted' => true]);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('PUT', $this->proposalsUrl($event).'/'.$lockdown.'/owned', ['owned' => true]);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('GET', $this->adminUrl($event, 'game-proposals'));
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('"voters"', (string) $this->client->getResponse()->getContent());

        $this->loginAs($this->admin());
        $this->client->jsonRequest('GET', $this->adminUrl($event, 'game-proposals'));
        self::assertResponseIsSuccessful();
        $data = $this->data();
        self::assertSame(2, $data['registrants']);
        $proposals = $data['proposals'];
        self::assertIsArray($proposals);
        self::assertIsArray($proposals[0]);
        self::assertSame(['Alice', ['Alice', 'Bob'], ['Bob']], [$proposals[0]['authorName'], $proposals[0]['voters'], $proposals[0]['owners']]);
    }

    public function testTheAdminTakesAProposalOutWithAReasonItsAuthorSees(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org', 'Alice');
        $this->loginAs($alice);
        $lockdown = $this->propose($event, self::LOCKDOWN);
        $this->propose($event, self::HOLLOW_KNIGHT);

        $this->client->jsonRequest('DELETE', $this->adminUrl($event, 'game-proposals/'.$lockdown), ['reason' => 'Hors sujet']);
        self::assertResponseStatusCodeSame(403);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('DELETE', $this->adminUrl($event, 'game-proposals/'.$lockdown), ['reason' => '  ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('game_proposal_removal_reason_invalid', $this->errorCode());
        $this->client->jsonRequest('DELETE', $this->adminUrl($event, 'game-proposals/'.$lockdown), ['reason' => 'Hors sujet pour cette soirée']);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('DELETE', $this->adminUrl($event, 'game-proposals/'.$lockdown), ['reason' => 'Encore']);
        self::assertResponseStatusCodeSame(409);

        // Out of the public list; the admin still sees it, last.
        $this->client->jsonRequest('GET', $this->adminUrl($event, 'game-proposals'));
        $proposals = $this->data()['proposals'];
        self::assertIsArray($proposals);
        self::assertIsArray($proposals[1]);
        self::assertSame([$lockdown, true, 'Hors sujet pour cette soirée'], [$proposals[1]['id'], $proposals[1]['removed'], $proposals[1]['removalReason']]);

        $this->loginAs($alice);
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        $public = $data['proposals'];
        self::assertIsArray($public);
        self::assertCount(1, $public);
        self::assertSame([['name' => 'Lockdown Protocol', 'reason' => 'Hors sujet pour cette soirée']], $data['myRemoved']);

        // Its votes no longer count, and it cannot be proposed or voted for again.
        $this->client->jsonRequest('PUT', $this->proposalsUrl($event).'/'.$lockdown.'/vote', ['voted' => true]);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposal_removed', $this->errorCode());

        // Its author cannot withdraw it, which would lift the block.
        $this->client->jsonRequest('DELETE', $this->proposalsUrl($event).'/'.$lockdown);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposal_removed', $this->errorCode());

        // Another registrant does not see the reason.
        $this->loginAs($this->registrant($event, 'bob@example.org', 'Bob'));
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        self::assertSame([], $this->data()['myRemoved']);
    }

    public function testAGameOfTheProgrammeIsNotTakenOutSilently(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org', 'Alice'));
        $lockdown = $this->propose($event, self::LOCKDOWN);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => [$lockdown]]);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('DELETE', $this->adminUrl($event, 'game-proposals/'.$lockdown), ['reason' => 'Hors sujet']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposal_retained', $this->errorCode());
    }

    public function testClosedProposalsStillTakeVotes(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org', 'Alice');
        $bob = $this->registrant($event, 'bob@example.org', 'Bob');
        $this->loginAs($alice);
        $lockdown = $this->propose($event, self::LOCKDOWN);

        $this->loginAs($bob);
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-proposals-closed'), ['closed' => true]);
        self::assertResponseStatusCodeSame(403);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-proposals-closed'), ['closed' => 'yes']);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-proposals-closed'), ['closed' => true]);
        self::assertResponseIsSuccessful();

        $this->loginAs($bob);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::HOLLOW_KNIGHT]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposals_closed', $this->errorCode());
        // Proposing a game already in the list is still a vote for it.
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseIsSuccessful();
        self::assertSame($lockdown, $this->data()['proposalId']);
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        self::assertIsArray($data['vote']);
        self::assertSame([true, false, false], [$data['vote']['open'], $data['vote']['proposalsOpen'], $data['canPropose']]);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-proposals-closed'), ['closed' => false]);
        self::assertResponseIsSuccessful();
        $this->loginAs($bob);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::HOLLOW_KNIGHT]);
        self::assertResponseStatusCodeSame(201);
    }

    private function votingEvent(): Event
    {
        $event = $this->createEvent('Soirée Lockdown', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);
        $event->configureGameVote(true, null, new \DateTimeImmutable('2026-05-01T10:00:00+00:00'));
        $this->entityManager->flush();

        return $event;
    }

    private function registrant(Event $event, string $email, string $displayName = 'Test User'): User
    {
        $user = $this->createUser($email, displayName: $displayName);
        $this->createRegistration($event->getId(), $user->getId());

        return $user;
    }

    private function admin(): User
    {
        return $this->createUser(bin2hex(random_bytes(4)).'-admin@example.org', ['ROLE_ADMIN']);
    }

    private function propose(Event $event, int $igdbId): string
    {
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => $igdbId]);
        $id = $this->data()['proposalId'];
        self::assertIsString($id);

        return $id;
    }

    private function proposalsUrl(Event $event): string
    {
        return '/api/v1/events/'.$event->getId().'/game-proposals';
    }

    private function adminUrl(Event $event, string $path): string
    {
        return '/api/v1/admin/events/'.$event->getId().'/'.$path;
    }

    /**
     * @return array<mixed>
     *
     * @phpstan-impure the last response, which each request changes
     */
    private function data(): array
    {
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);

        return $data;
    }

    private function errorCode(): mixed
    {
        $error = $this->decodedJsonResponse()['error'] ?? null;
        self::assertIsArray($error);

        return $error['code'] ?? null;
    }
}
