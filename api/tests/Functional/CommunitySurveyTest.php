<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\User;
use App\Membership\Domain\Entity\Membership;
use App\Sessions\Domain\Entity\Session;
use App\Sessions\Domain\Entity\SessionSlot;
use App\Surveys\Application\Query\SurveyAudienceQueryInterface;
use App\Surveys\Application\Support\SurveyScope;
use App\Surveys\Domain\Enum\SurveyAudience;
use Doctrine\DBAL\Connection;

/** Story 51.7: a survey with no event, to the community, a computed audience. */
final class CommunitySurveyTest extends FunctionalTestCase
{
    private const string OPEN = '2026-01-01T00:00:00+00:00';
    private const string CLOSE = '2030-01-01T00:00:00+00:00';

    public function testAnAdminWritesAndListsACommunitySurvey(): void
    {
        $this->loginAs($this->admin());

        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'Quel jeu pour la prochaine hebdo ?']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();

        $survey = $this->survey($id);
        self::assertNull($survey['eventId']);
        self::assertSame('members', $survey['audience']);
        self::assertSame([], $survey['audienceEventIds']);
        self::assertFalse($survey['sendEmail'], 'A community survey never e-mails everyone by default.');
        self::assertSame(1, $survey['audienceSize'], 'The admin is the only account.');

        $this->client->request('GET', '/api/v1/admin/surveys');
        self::assertResponseIsSuccessful();
        self::assertSame([$id], array_column($this->listed(), 'id'));

        // The event lists do not show it.
        $eventId = $this->eventId('ArchiLAN 4');
        $this->client->request('GET', '/api/v1/admin/events/'.$eventId.'/surveys');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->listed());
    }

    public function testAnAudienceMustFitTheKindOfSurvey(): void
    {
        $this->loginAs($this->admin());
        $eventId = $this->eventId('ArchiLAN 4');

        $refusals = [
            ['/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'registrants'], 'survey_audience_invalid'],
            ['/api/v1/admin/events/'.$eventId.'/surveys', ['title' => 'T', 'audience' => 'members'], 'survey_audience_invalid'],
            ['/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'alumni'], 'survey_audience_events_invalid'],
            ['/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'alumni', 'audienceEventIds' => ['unknown']], 'survey_audience_events_invalid'],
        ];
        foreach ($refusals as [$url, $body, $code]) {
            $this->client->jsonRequest('POST', $url, $body);
            self::assertResponseStatusCodeSame(422, $code);
            self::assertSame($code, $this->errorCode());
        }
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T', 'audienceEventIds' => 'all']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->rows('survey'));
    }

    public function testEachCommunityAudienceReachesItsMembers(): void
    {
        $admin = $this->admin();
        $adherent = $this->createUser('adherent@example.org', displayName: 'Adhérent');
        $expired = $this->createUser('expired@example.org', displayName: 'Expiré');
        $unverified = $this->createUser('unverified@example.org', displayName: 'Non vérifié', emailVerified: false);
        $banned = $this->createUser('banned@example.org', displayName: 'Banni');
        $player = $this->createUser('player@example.org', displayName: 'Joueur');
        $absent = $this->createUser('absent@example.org', displayName: 'Absent');
        $banned->ban('Spam', new \DateTimeImmutable('2026-06-01T10:00:00+00:00'));
        $this->entityManager->flush();
        $now = new \DateTimeImmutable();
        $this->entityManager->persist(Membership::create($adherent->getId(), $now->modify('-1 month'), $now->modify('+11 months'), 'admin', null, null, $now));
        $this->entityManager->persist(Membership::create($expired->getId(), $now->modify('-13 months'), $now->modify('-1 month'), 'admin', null, null, $now));

        // ArchiLAN 3 ran a session: its participants are those with a slot in it. ArchiLAN 2 never ran one: every
        // confirmed registration counts.
        $played = $this->eventId('ArchiLAN 3');
        $playerRegistration = $this->createRegistration($played, $player->getId());
        $playerRegistration->confirm(new \DateTimeImmutable('2026-05-02T10:00:00+00:00'));
        $this->createRegistration($played, $absent->getId())->confirm(new \DateTimeImmutable('2026-05-02T10:00:00+00:00'));
        $session = Session::createRunning('session-1', $played, 'localhost', 38281, null, null, new \DateTimeImmutable('2026-06-05T10:00:00+00:00'));
        $this->entityManager->persist($session);
        $this->entityManager->persist(SessionSlot::create(bin2hex(random_bytes(16)), $session->getId(), $playerRegistration->getId(), 'game-1', 'Joueur', 1));
        $noSession = $this->eventId('ArchiLAN 2');
        $this->createRegistration($noSession, $adherent->getId())->confirm(new \DateTimeImmutable('2026-05-02T10:00:00+00:00'));
        $this->entityManager->flush();

        $this->loginAs($admin);
        $everyone = $this->publishedSurvey(['audience' => 'members']);
        $adherents = $this->publishedSurvey(['audience' => 'adherents']);
        $alumni = $this->publishedSurvey(['audience' => 'alumni', 'audienceEventIds' => [$played, $noSession]]);

        self::assertSame(['Absent', 'Adhérent', 'Expiré', 'Jean', 'Joueur', 'Non vérifié'], $this->audienceNames($everyone), 'Everyone but the banned.');
        self::assertSame(['Adhérent'], $this->audienceNames($adherents));
        self::assertSame(['Adhérent', 'Joueur'], $this->audienceNames($alumni));
        self::assertSame(6, $this->survey($everyone)['audienceSize']);

        // An account answers a survey of its audience, and only that.
        $this->loginAs($unverified);
        $this->client->request('GET', '/api/v1/surveys/'.$everyone.'/my-response');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/surveys/'.$adherents.'/my-response');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('survey_not_eligible', $this->errorCode());
    }

    public function testThePublishedAudienceAndItsEventsAreFixed(): void
    {
        $this->loginAs($this->admin());
        $first = $this->eventId('ArchiLAN 2');
        $second = $this->eventId('ArchiLAN 3');
        $id = $this->publishedSurvey(['audience' => 'alumni', 'audienceEventIds' => [$first]]);

        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$id, ['audienceEventIds' => [$first, $second]]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('survey_locked_field', $this->errorCode());
        // The lock is said before an unknown event is looked up; the same events, spaced, are no change.
        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$id, ['audienceEventIds' => [$first, 'unknown']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('survey_locked_field', $this->errorCode());
        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$id, ['audienceEventIds' => [' '.$first.' '], 'title' => 'Nouveau titre']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([$first], $this->survey($id)['audienceEventIds']);
    }

    public function testEventIdsAreTrimmedCappedAndOnlyKeptForAlumni(): void
    {
        $this->loginAs($this->admin());
        $event = $this->eventId('ArchiLAN 2');

        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'alumni', 'audienceEventIds' => [' '.$event.' ']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([$event], $this->survey($this->createdId())['audienceEventIds']);

        // Over the cap: refused by the survey, before any event is looked up.
        $many = array_map(static fn (int $i): string => 'e'.$i, range(1, 21));
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'alumni', 'audienceEventIds' => $many]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('survey_audience_events_invalid', $this->errorCode());

        // Another audience drops the events, unknown or not.
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'members', 'audienceEventIds' => ['unknown']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $this->survey($this->createdId())['audienceEventIds']);
    }

    public function testAnEventAudienceWithoutItsEventReachesNobody(): void
    {
        $audience = self::getContainer()->get(SurveyAudienceQueryInterface::class);
        self::assertInstanceOf(SurveyAudienceQueryInterface::class, $audience);
        $this->admin();
        $scope = new SurveyScope(SurveyAudience::Registrants, null);

        self::assertSame([], $audience->members($scope));
        self::assertSame(0, $audience->size($scope));
        self::assertSame([], $audience->unanswered($scope, 'survey'));
    }

    public function testEveryCommunityRouteIsForAdmins(): void
    {
        $this->client->request('GET', '/api/v1/admin/surveys');
        self::assertResponseStatusCodeSame(401);
        $this->loginAs($this->createUser('member@example.org'));
        $this->client->request('GET', '/api/v1/admin/surveys');
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T']);
        self::assertResponseStatusCodeSame(403);
    }

    private function admin(): User
    {
        return $this->createUser('admin@example.org', ['ROLE_USER', 'ROLE_ADMIN'], 'Jean');
    }

    private function eventId(string $title): string
    {
        return $this->createEvent(
            $title,
            new \DateTimeImmutable('2026-06-05T09:00:00+00:00'),
            new \DateTimeImmutable('2026-06-06T18:00:00+00:00'),
        )->getId();
    }

    /** @param array<string, mixed> $fields */
    private function publishedSurvey(array $fields): string
    {
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'Ton avis', 'opensAt' => self::OPEN, 'closesAt' => self::CLOSE, ...$fields]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys/'.$id.'/questions', ['kind' => 'rating', 'label' => 'Une note ?', 'required' => true]);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('POST', '/api/v1/admin/surveys/'.$id.'/publish');
        self::assertResponseStatusCodeSame(204);

        return $id;
    }

    /** @return array<mixed> */
    private function survey(string $id): array
    {
        $this->client->request('GET', '/api/v1/admin/surveys/'.$id);
        self::assertResponseIsSuccessful();
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);

        return $data;
    }

    /** @return list<string> */
    private function audienceNames(string $surveyId): array
    {
        $this->client->request('GET', '/api/v1/admin/surveys/'.$surveyId.'/non-respondents');
        self::assertResponseIsSuccessful();
        $names = [];
        foreach ($this->listed() as $member) {
            self::assertIsString($member['displayName'] ?? null);
            self::assertNull($member['registrationId'] ?? null);
            $names[] = $member['displayName'];
        }

        return $names;
    }

    /** @return list<array<mixed>> */
    private function listed(): array
    {
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);
        self::assertTrue(array_is_list($data));
        $rows = [];
        foreach ($data as $row) {
            self::assertIsArray($row);
            $rows[] = $row;
        }

        return $rows;
    }

    private function createdId(): string
    {
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);
        self::assertIsString($data['id'] ?? null);

        return $data['id'];
    }

    private function errorCode(): string
    {
        $error = $this->decodedJsonResponse()['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
    }

    private function rows(string $table): int
    {
        $count = $this->connection()->createQueryBuilder()->select('COUNT(*)')->from($table)->executeQuery()->fetchOne();

        return is_numeric($count) ? (int) $count : 0;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
