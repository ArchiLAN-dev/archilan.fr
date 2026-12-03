<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Membership\Domain\Entity\Membership;
use Doctrine\DBAL\Connection;

/** Story 51.8: every survey asked of a member, community and event surveys alike, at `GET /api/v1/me/surveys`. */
final class MySurveysTest extends FunctionalTestCase
{
    private const string OPEN = '2026-01-01T00:00:00+00:00';
    private const string CLOSE = '2030-01-01T00:00:00+00:00';

    public function testAMemberSeesExactlyTheSurveysOfTheirAudience(): void
    {
        $admin = $this->createUser('admin@example.org', ['ROLE_USER', 'ROLE_ADMIN'], 'Jean');
        $adherent = $this->createUser('adherent@example.org', displayName: 'Adhérent');
        $other = $this->createUser('other@example.org', displayName: 'Autre');
        $now = new \DateTimeImmutable();
        $this->entityManager->persist(Membership::create($adherent->getId(), $now->modify('-1 month'), $now->modify('+11 months'), 'admin', null, null, $now));
        $event = $this->createEvent('ArchiLAN 4', new \DateTimeImmutable('2026-06-05T09:00:00+00:00'), new \DateTimeImmutable('2026-06-06T18:00:00+00:00'));
        $this->createRegistration($event->getId(), $adherent->getId());
        $this->entityManager->flush();

        $this->loginAs($admin);
        $everyone = $this->communitySurvey('Pour tous', 'members');
        $adherents = $this->communitySurvey('Pour les adhérents', 'adherents', closesAt: '2029-01-01T00:00:00+00:00');
        $eventSurvey = $this->eventSurvey($event->getId());
        // A draft is nobody's survey yet.
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'Brouillon', 'opensAt' => self::OPEN, 'closesAt' => self::CLOSE]);
        self::assertResponseStatusCodeSame(201);

        $this->loginAs($adherent);
        $mine = $this->mine();
        self::assertSame([$adherents, $eventSurvey, $everyone], array_column($mine, 'id'), 'Closing soonest first.');
        self::assertSame(['id' => $adherents, 'title' => 'Pour les adhérents', 'eventId' => null, 'eventTitle' => null, 'anonymous' => false, 'closesAt' => '2029-01-01T00:00:00+00:00', 'closed' => false, 'answered' => false], $mine[0]);
        self::assertSame($event->getId(), $mine[1]['eventId']);
        self::assertSame('ArchiLAN 4', $mine[1]['eventTitle']);

        // Neither an adherent nor registered: the community survey to everyone only.
        $this->loginAs($other);
        self::assertSame([$everyone], array_column($this->mine(), 'id'));

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/api/v1/me/surveys');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAGroupSurveyIsListedToTheGroupsMembersOnly(): void
    {
        $admin = $this->createUser('admin@example.org', ['ROLE_USER', 'ROLE_ADMIN'], 'Jean');
        $inGroup = $this->createUser('in@example.org', displayName: 'Dedans');
        $outside = $this->createUser('out@example.org', displayName: 'Dehors');
        $this->loginAs($admin);
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => 'Bêta-testeurs']);
        self::assertResponseStatusCodeSame(201);
        $groupId = $this->createdId();
        $this->client->request('PUT', '/api/v1/admin/member-groups/'.$groupId.'/members/'.$inGroup->getId());
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'Pour le groupe', 'audience' => 'group', 'audienceGroupId' => $groupId, 'opensAt' => self::OPEN, 'closesAt' => self::CLOSE]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys/'.$id.'/questions', ['kind' => 'rating', 'label' => 'Une note ?', 'required' => true]);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('POST', '/api/v1/admin/surveys/'.$id.'/publish');
        self::assertResponseStatusCodeSame(204);

        $this->loginAs($inGroup);
        self::assertSame([$id], array_column($this->mine(), 'id'));
        $this->loginAs($outside);
        self::assertSame([], $this->mine());
    }

    public function testAnAnsweredSurveyStaysListedThirtyDaysAfterItCloses(): void
    {
        $admin = $this->createUser('admin@example.org', ['ROLE_USER', 'ROLE_ADMIN'], 'Jean');
        $member = $this->createUser('member@example.org', displayName: 'Membre');
        $this->loginAs($admin);
        $answered = $this->communitySurvey('Répondu', 'members');
        $recent = $this->communitySurvey('Fermé sans réponse', 'members');
        $old = $this->communitySurvey('Fermé il y a longtemps', 'members');

        $this->loginAs($member);
        foreach ([$answered, $old] as $id) {
            $this->client->jsonRequest('PUT', '/api/v1/surveys/'.$id.'/my-response', ['answers' => [['questionId' => $this->questionOf($id), 'rating' => 4]]]);
            self::assertResponseStatusCodeSame(204);
        }
        self::assertSame([true, false, true], array_column($this->mine(), 'answered'));

        $now = new \DateTimeImmutable();
        $this->closeAt($answered, $now->modify('-5 days'));
        $this->closeAt($recent, $now->modify('-5 days'));
        $this->closeAt($old, $now->modify('-40 days'));

        $mine = $this->mine();
        self::assertSame([$answered], array_column($mine, 'id'), 'A closed survey stays only as a recent answer.');
        self::assertTrue($mine[0]['closed']);
        self::assertTrue($mine[0]['answered']);
    }

    private function communitySurvey(string $title, string $audience, string $closesAt = self::CLOSE): string
    {
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => $title, 'audience' => $audience, 'opensAt' => self::OPEN, 'closesAt' => $closesAt]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys/'.$id.'/questions', ['kind' => 'rating', 'label' => 'Une note ?', 'required' => true]);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('POST', '/api/v1/admin/surveys/'.$id.'/publish');
        self::assertResponseStatusCodeSame(204);

        return $id;
    }

    private function eventSurvey(string $eventId): string
    {
        $this->client->jsonRequest('POST', '/api/v1/admin/events/'.$eventId.'/surveys', ['title' => 'Viens-tu ?', 'opensAt' => self::OPEN, 'closesAt' => '2029-06-01T00:00:00+00:00']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys/'.$id.'/questions', ['kind' => 'rating', 'label' => 'Une note ?', 'required' => true]);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('POST', '/api/v1/admin/surveys/'.$id.'/publish');
        self::assertResponseStatusCodeSame(204);

        return $id;
    }

    /** @return list<array<mixed>> */
    private function mine(): array
    {
        $this->client->request('GET', '/api/v1/me/surveys');
        self::assertResponseIsSuccessful();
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

    private function questionOf(string $surveyId): string
    {
        $id = $this->connection()->createQueryBuilder()->select('id')->from('survey_question')->where('survey_id = :survey')
            ->setParameter('survey', $surveyId)->executeQuery()->fetchOne();
        self::assertIsString($id);

        return $id;
    }

    private function closeAt(string $surveyId, \DateTimeImmutable $at): void
    {
        $this->connection()->createQueryBuilder()->update('survey')->set('closes_at', ':at')->where('id = :id')
            ->setParameter('at', $at->format('Y-m-d H:i:sP'))->setParameter('id', $surveyId)->executeStatement();
    }

    private function createdId(): string
    {
        $data = $this->decodedJsonResponse()['data'] ?? null;
        self::assertIsArray($data);
        self::assertIsString($data['id'] ?? null);

        return $data['id'];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
