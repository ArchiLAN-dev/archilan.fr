<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Communications\Application\Message\EventGamesSelectedMessage;
use App\Events\Domain\Entity\Event;
use App\GameProposals\Application\Message\NotifyEventGamesRecipientJob;
use App\GameSelection\Infrastructure\Double\StubIgdbHttpClient;
use App\Identity\Domain\Entity\User;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** Story 57.5: the admin closes the vote and retains the games of the evening; the registrants are told. */
final class GamePicksApiTest extends FunctionalTestCase
{
    private const int LOCKDOWN = 250616;
    private const int HOLLOW_KNIGHT = 1234;

    protected function setUp(): void
    {
        StubIgdbHttpClient::reset();

        parent::setUp();
    }

    public function testTheAdminClosesTheVoteBeforeItsDate(): void
    {
        $event = $this->votingEvent();
        $member = $this->registrant($event, 'member@example.org');

        $this->loginAs($member);
        $this->client->jsonRequest('POST', $this->adminUrl($event, 'game-vote/close'));
        self::assertResponseStatusCodeSame(403);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('POST', $this->adminUrl($event, 'game-vote/close'));
        self::assertResponseIsSuccessful();

        $this->loginAs($member);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_vote_closed', $this->errorCode());
        $this->client->jsonRequest('GET', '/api/v1/events/'.$event->getId());
        $data = $this->data();
        self::assertIsArray($data['gameVote']);
        self::assertFalse($data['gameVote']['open']);
    }

    public function testTheAdminRetainsGamesInTheirOrderAndTheRegistrantsAreToldOnce(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org', 'Alice');
        $this->registrant($event, 'bob@example.org', 'Bob');
        $this->loginAs($alice);
        $lockdown = $this->propose($event, self::LOCKDOWN);
        $hollow = $this->propose($event, self::HOLLOW_KNIGHT);

        $this->loginAs($alice);
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => [$hollow]]);
        self::assertResponseStatusCodeSame(403);

        $this->loginAs($this->admin());
        // The vote is indicative: the least voted game may come first.
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => [$hollow, $lockdown]]);
        self::assertResponseIsSuccessful();
        $jobs = $this->sentJobs();
        self::assertCount(2, $jobs);
        self::assertSame('event_games_selected', $jobs[0]->type);
        self::assertSame(['Hollow Knight', 'Lockdown Protocol'], $jobs[0]->payload['games']);
        self::assertInstanceOf(EventGamesSelectedMessage::class, $jobs[0]->mail);
        self::assertSame(['Hollow Knight', 'Lockdown Protocol'], $jobs[0]->mail->games);

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        self::assertIsArray($data['vote']);
        self::assertFalse($data['vote']['open'], 'retaining closes the vote');
        $proposals = $data['proposals'];
        self::assertIsArray($proposals);
        self::assertIsArray($proposals[0]);
        self::assertIsArray($proposals[1]);
        self::assertSame([$hollow, 1, 367520], [$proposals[0]['id'], $proposals[0]['selectedRank'], $proposals[0]['steamAppId']]);
        self::assertSame([$lockdown, 2], [$proposals[1]['id'], $proposals[1]['selectedRank']]);

        // A change tells the registrants again, without an e-mail.
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => [$lockdown]]);
        self::assertResponseIsSuccessful();
        $jobs = $this->sentJobs();
        self::assertCount(2, $jobs);
        self::assertSame('event_games_updated', $jobs[0]->type);
        self::assertNull($jobs[0]->mail);
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $proposals = $this->data()['proposals'];
        self::assertIsArray($proposals);
        self::assertIsArray($proposals[0]);
        self::assertIsArray($proposals[1]);
        self::assertSame([$lockdown, 1], [$proposals[0]['id'], $proposals[0]['selectedRank']]);
        self::assertNull($proposals[1]['selectedRank']);
    }

    public function testOnlyTheEventsActiveProposalsCanBeRetained(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $lockdown = $this->propose($event, self::LOCKDOWN);

        $this->loginAs($this->admin());
        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => ['unknown']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('game_proposal_not_found', $this->errorCode());

        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => [$lockdown, $lockdown]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('game_selection_duplicate', $this->errorCode());

        $this->client->jsonRequest('PUT', $this->adminUrl($event, 'game-picks'), ['proposalIds' => 'all']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->sentJobs(), 'nobody is told of a refused selection');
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

    /**
     * The announcement jobs of the last request.
     *
     * @return list<NotifyEventGamesRecipientJob>
     */
    private function sentJobs(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $jobs = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof NotifyEventGamesRecipientJob) {
                $jobs[] = $message;
            }
        }

        return $jobs;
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
