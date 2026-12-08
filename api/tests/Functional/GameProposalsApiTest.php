<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Events\Domain\Entity\Event;
use App\GameProposals\Domain\Entity\GameProposal;
use App\GameSelection\Infrastructure\Double\StubIgdbHttpClient;
use App\Identity\Domain\Entity\User;
use App\Registrations\Domain\Entity\Registration;

/** Story 57.3: the registrants of an evening propose games, read from IGDB, for the others to vote on. */
final class GameProposalsApiTest extends FunctionalTestCase
{
    private const int LOCKDOWN = 250616;
    private const int HOLLOW_KNIGHT = 1234;

    protected function setUp(): void
    {
        StubIgdbHttpClient::reset();

        parent::setUp();
    }

    public function testTheAdminOpensTheVoteWhichClosesTheDayBefore(): void
    {
        $event = $this->createEvent('Soirée', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);
        $this->loginAs($this->createUser('admin@example.org', ['ROLE_ADMIN']));

        $this->client->jsonRequest('PUT', '/api/v1/admin/events/'.$event->getId().'/game-vote', ['enabled' => true]);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('GET', '/api/v1/admin/events/'.$event->getId());
        $data = $this->data();
        self::assertTrue($data['gameVoteEnabled']);
        self::assertSame('2027-06-14T18:00:00+00:00', $data['gameVoteClosesAt']);

        $this->client->jsonRequest('GET', '/api/v1/events/'.$event->getId());
        self::assertSame(['closesAt' => '2027-06-14T18:00:00+00:00', 'open' => true], $this->data()['gameVote']);
    }

    public function testTheVoteCannotCloseAfterTheStart(): void
    {
        $event = $this->createEvent('Soirée', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);
        $this->loginAs($this->createUser('admin@example.org', ['ROLE_ADMIN']));

        $this->client->jsonRequest('PUT', '/api/v1/admin/events/'.$event->getId().'/game-vote', ['enabled' => true, 'closesAt' => '2027-06-15T19:00:00+00:00']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('game_vote_closes_after_start', $this->errorCode());
    }

    public function testAMemberCannotOpenTheVote(): void
    {
        $event = $this->createEvent('Soirée', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);
        $this->loginAs($this->createUser('member@example.org'));

        $this->client->jsonRequest('PUT', '/api/v1/admin/events/'.$event->getId().'/game-vote', ['enabled' => true]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEventWithoutAVoteHasNoProposals(): void
    {
        $event = $this->createEvent('LAN', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);

        $this->client->jsonRequest('GET', '/api/v1/events/'.$event->getId().'/game-proposals');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('game_vote_not_found', $this->errorCode());
    }

    public function testARegistrantProposesAGameReadFromIgdb(): void
    {
        $event = $this->votingEvent();
        $member = $this->registrant($event, 'member@example.org', 'Alice');
        $this->loginAs($member);

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($this->data()['created']);

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        self::assertTrue($data['registered']);
        self::assertTrue($data['canPropose']);
        self::assertSame(5, $data['limit']);
        self::assertIsArray($data['proposals']);
        self::assertCount(1, $data['proposals']);
        $proposal = $data['proposals'][0];
        self::assertIsArray($proposal);
        self::assertSame(self::LOCKDOWN, $proposal['igdbId']);
        self::assertSame('Lockdown Protocol', $proposal['name']);
        self::assertSame(8, $proposal['maxPlayersOnline']);
        self::assertSame(['PC (Microsoft Windows)'], $proposal['platforms']);
        self::assertSame('Alice', $proposal['authorName']);
        self::assertTrue($proposal['mine']);
        self::assertArrayNotHasKey('authorId', $proposal);
    }

    public function testAGuestReadsTheProposalsButCannotPropose(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'member@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $this->client->getCookieJar()->clear();

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        self::assertFalse($data['registered']);
        self::assertFalse($data['canPropose']);
        self::assertIsArray($data['proposals']);
        self::assertIsArray($data['proposals'][0]);
        self::assertFalse($data['proposals'][0]['mine']);

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::HOLLOW_KNIGHT]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testAGameAlreadyProposedIsNotProposedTwice(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $firstId = $this->data()['proposalId'];

        $this->loginAs($this->registrant($event, 'bob@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['proposalId' => $firstId, 'created' => false], $this->data());
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $list = $this->data()['proposals'];
        self::assertIsArray($list);
        self::assertCount(1, $list);
    }

    public function testOnlyRegistrantsPropose(): void
    {
        $event = $this->votingEvent();
        $cancelled = $this->createUser('cancelled@example.org');
        $this->createRegistration($event->getId(), $cancelled->getId(), Registration::STATUS_CANCELLED);

        $this->loginAs($this->createUser('stranger@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('game_vote_not_registered', $this->errorCode());

        $this->loginAs($cancelled);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testNoProposalOnceTheVoteIsOver(): void
    {
        $event = $this->createEvent('Soirée', new \DateTimeImmutable('2027-06-15T18:00:00+00:00'), new \DateTimeImmutable('2027-06-16T02:00:00+00:00'), published: true);
        $event->configureGameVote(true, new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        $this->entityManager->flush();
        $this->loginAs($this->registrant($event, 'member@example.org'));

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_vote_closed', $this->errorCode());

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $data = $this->data();
        self::assertFalse($data['canPropose']);
        self::assertIsArray($data['vote']);
        self::assertFalse($data['vote']['open']);
    }

    public function testAnUnknownGameIsRefused(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'member@example.org'));

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => 999999]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('igdb_game_not_found', $this->errorCode());

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => 'lockdown']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testAMemberProposesFiveGamesAtMost(): void
    {
        $event = $this->votingEvent();
        $member = $this->registrant($event, 'member@example.org');
        $this->loginAs($member);
        for ($i = 0; $i < 5; ++$i) {
            $this->seedProposal($event, 9000 + $i, $member);
        }

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        self::assertFalse($this->data()['canPropose']);

        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposal_limit', $this->errorCode());
    }

    public function testTheAuthorWithdrawsTheirProposal(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org');
        $this->loginAs($alice);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $proposalId = $this->data()['proposalId'];
        self::assertIsString($proposalId);

        $this->loginAs($this->registrant($event, 'bob@example.org'));
        $this->client->jsonRequest('DELETE', $this->proposalsUrl($event).'/'.$proposalId);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('game_proposal_not_author', $this->errorCode());

        $this->loginAs($alice);
        $this->client->jsonRequest('DELETE', $this->proposalsUrl($event).'/'.$proposalId);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        self::assertSame([], $this->data()['proposals']);

        // Withdrawn, the game can be proposed again.
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testAProposalOfAnotherEventIsNotFound(): void
    {
        $event = $this->votingEvent();
        $other = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $proposalId = $this->data()['proposalId'];
        self::assertIsString($proposalId);

        $this->client->jsonRequest('DELETE', $this->proposalsUrl($other).'/'.$proposalId);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAuthorVotesForTheirGameAndADuplicateIsAVote(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);

        $this->loginAs($this->registrant($event, 'bob@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertResponseStatusCodeSame(200);
        $meta = $this->decodedJsonResponse()['meta'] ?? null;
        self::assertIsArray($meta);
        self::assertSame('Ce jeu est déjà proposé : ton vote est compté.', $meta['message']);

        $proposal = $this->onlyProposal($event);
        self::assertSame(2, $proposal['votes']);
        self::assertTrue($proposal['myVote']);
        self::assertFalse($proposal['myOwned']);
    }

    public function testARegistrantVotesOwnsAndChangesTheirMind(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $proposalId = $this->data()['proposalId'];
        self::assertIsString($proposalId);
        $url = $this->proposalsUrl($event).'/'.$proposalId;

        $this->loginAs($this->registrant($event, 'bob@example.org'));
        $this->client->jsonRequest('PUT', $url.'/owned', ['owned' => true]);
        self::assertResponseIsSuccessful();
        $proposal = $this->onlyProposal($event);
        self::assertSame(1, $proposal['votes'], 'owning is not voting');
        self::assertSame(1, $proposal['owners']);
        self::assertTrue($proposal['myOwned']);
        self::assertFalse($proposal['myVote']);

        $this->client->jsonRequest('PUT', $url.'/vote', ['voted' => true]);
        $this->client->jsonRequest('PUT', $url.'/vote', ['voted' => true]);
        self::assertSame(2, $this->onlyProposal($event)['votes'], 'voting twice is one vote');

        $this->client->jsonRequest('PUT', $url.'/vote', ['voted' => false]);
        self::assertSame(1, $this->onlyProposal($event)['votes']);

        $this->client->jsonRequest('PUT', $url.'/vote', ['voted' => 'yes']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testOnlyRegistrantsVoteAndOnlyWhileTheVoteIsOpen(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org');
        $this->loginAs($alice);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $proposalId = $this->data()['proposalId'];
        self::assertIsString($proposalId);
        $url = $this->proposalsUrl($event).'/'.$proposalId;

        $this->loginAs($this->createUser('stranger@example.org'));
        $this->client->jsonRequest('PUT', $url.'/vote', ['voted' => true]);
        self::assertResponseStatusCodeSame(403);

        $this->closeVote($event);
        $this->loginAs($alice);
        $this->client->jsonRequest('PUT', $url.'/owned', ['owned' => true]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_vote_closed', $this->errorCode());
    }

    public function testACancelledRegistrationNoLongerCounts(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $bob = $this->createUser('bob@example.org');
        $registration = $this->createRegistration($event->getId(), $bob->getId());
        $this->loginAs($bob);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        self::assertSame(2, $this->onlyProposal($event)['votes']);

        // The requests reset the entity manager: read the registration again before changing it.
        $registration = $this->entityManager->find(Registration::class, $registration->getId());
        self::assertInstanceOf(Registration::class, $registration);
        $registration->cancel(new \DateTimeImmutable('2026-05-02T10:00:00+00:00'));
        $this->entityManager->flush();

        $this->client->getCookieJar()->clear();
        self::assertSame(1, $this->onlyProposal($event)['votes']);
        self::assertSame(1, $this->data()['registrants']);
    }

    public function testTheAuthorCannotWithdrawAGameOthersVoteFor(): void
    {
        $event = $this->votingEvent();
        $alice = $this->registrant($event, 'alice@example.org');
        $this->loginAs($alice);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        $proposalId = $this->data()['proposalId'];
        self::assertIsString($proposalId);
        $this->loginAs($this->registrant($event, 'bob@example.org'));
        $this->client->jsonRequest('PUT', $this->proposalsUrl($event).'/'.$proposalId.'/vote', ['voted' => true]);

        $this->loginAs($alice);
        $this->client->jsonRequest('DELETE', $this->proposalsUrl($event).'/'.$proposalId);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('game_proposal_has_votes', $this->errorCode());
    }

    public function testTheListIsRankedAndWarnsOfAGameTooSmall(): void
    {
        $event = $this->votingEvent();
        $this->loginAs($this->registrant($event, 'alice@example.org'));
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::HOLLOW_KNIGHT]);
        $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        for ($i = 0; $i < 8; ++$i) {
            $this->loginAs($this->registrant($event, "player{$i}@example.org"));
            $this->client->jsonRequest('POST', $this->proposalsUrl($event), ['igdbId' => self::LOCKDOWN]);
        }

        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $proposals = $this->data()['proposals'];
        self::assertIsArray($proposals);
        self::assertIsArray($proposals[0]);
        self::assertIsArray($proposals[1]);
        self::assertSame('Lockdown Protocol', $proposals[0]['name']);
        self::assertSame(9, $proposals[0]['votes']);
        self::assertTrue($proposals[0]['tooSmall'], '8 players at most for 9 registrants');
        self::assertFalse($proposals[1]['tooSmall'], 'unknown maximum, no warning');
    }

    /**
     * @return array<mixed>
     */
    private function onlyProposal(Event $event): array
    {
        $this->client->jsonRequest('GET', $this->proposalsUrl($event));
        $proposals = $this->data()['proposals'];
        self::assertIsArray($proposals);
        self::assertCount(1, $proposals);
        self::assertIsArray($proposals[0]);

        return $proposals[0];
    }

    private function closeVote(Event $event): void
    {
        // The requests reset the entity manager: read the event again before changing it.
        $event = $this->entityManager->find(Event::class, $event->getId());
        self::assertInstanceOf(Event::class, $event);
        $event->configureGameVote(true, new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), new \DateTimeImmutable('2026-01-01T00:00:00+00:00'));
        $this->entityManager->flush();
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

    private function seedProposal(Event $event, int $igdbId, User $author): void
    {
        $this->entityManager->persist(GameProposal::propose(
            bin2hex(random_bytes(16)),
            $event->getId(),
            $igdbId,
            'Jeu '.$igdbId,
            'jeu-'.$igdbId,
            null,
            [],
            null,
            null,
            $author->getId(),
            new \DateTimeImmutable('2026-05-01T10:00:00+00:00'),
        ));
        $this->entityManager->flush();
    }

    private function proposalsUrl(Event $event): string
    {
        return '/api/v1/events/'.$event->getId().'/game-proposals';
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
