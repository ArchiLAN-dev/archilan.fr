<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\User;
use App\Surveys\Application\Query\SurveyAudienceQueryInterface;
use App\Surveys\Application\Support\SurveyScope;
use App\Surveys\Domain\Enum\SurveyAudience;
use Doctrine\DBAL\Connection;

/** Story 51.9: the admin groups of members, and the community surveys that speak to one. */
final class MemberGroupTest extends FunctionalTestCase
{
    private const string OPEN = '2026-01-01T00:00:00+00:00';
    private const string CLOSE = '2030-01-01T00:00:00+00:00';

    public function testAnAdminWritesAGroupAndItsMembers(): void
    {
        $this->loginAs($this->admin());
        $alice = $this->createUser('alice@example.org', displayName: 'Alice');
        $bob = $this->createUser('bob@example.org', displayName: 'Bob');

        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => '  Bêta-testeurs ', 'description' => 'Ceux qui essaient avant tout le monde.']);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();

        // Adding twice and removing someone who is not in it change nothing.
        foreach ([$bob, $alice, $alice] as $user) {
            $this->client->request('PUT', '/api/v1/admin/member-groups/'.$id.'/members/'.$user->getId());
            self::assertResponseStatusCodeSame(204);
        }
        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$id.'/members/'.$this->admin()->getId());
        self::assertResponseStatusCodeSame(204);

        $group = $this->group($id);
        self::assertSame('Bêta-testeurs', $group['name']);
        self::assertSame('Ceux qui essaient avant tout le monde.', $group['description']);
        self::assertSame(2, $group['memberCount']);
        self::assertIsArray($group['members']);
        self::assertSame(['Alice', 'Bob'], array_column($group['members'], 'displayName'));

        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$id.'/members/'.$bob->getId());
        self::assertResponseStatusCodeSame(204);
        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$id.'/members/'.$bob->getId());
        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->group($id)['memberCount']);

        $this->client->jsonRequest('PATCH', '/api/v1/admin/member-groups/'.$id, ['name' => 'Staff ArchiLAN 4', 'description' => '']);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/v1/admin/member-groups');
        self::assertResponseIsSuccessful();
        $listed = $this->listed();
        self::assertCount(1, $listed);
        self::assertSame('Staff ArchiLAN 4', $listed[0]['name']);
        self::assertNull($listed[0]['description']);
        self::assertSame(1, $listed[0]['memberCount']);
    }

    public function testAGroupNameIsUniqueAndValid(): void
    {
        $this->loginAs($this->admin());
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => 'Staff']);
        self::assertResponseStatusCodeSame(201);
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => 'Autre']);
        self::assertResponseStatusCodeSame(201);
        $other = $this->createdId();

        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => ' staff ']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('member_group_name_taken', $this->errorCode());
        $this->client->jsonRequest('PATCH', '/api/v1/admin/member-groups/'.$other, ['name' => 'STAFF']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('member_group_name_taken', $this->errorCode());
        // Its own name, in another case, is no clash.
        $this->client->jsonRequest('PATCH', '/api/v1/admin/member-groups/'.$other, ['name' => 'AUTRE']);
        self::assertResponseStatusCodeSame(204);

        foreach ([['name' => ''], ['name' => str_repeat('a', 61)], ['name' => 'X', 'description' => str_repeat('a', 501)]] as $body) {
            $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', $body);
            self::assertResponseStatusCodeSame(422);
        }
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => 42]);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('PUT', '/api/v1/admin/member-groups/'.$other.'/members/unknown');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('user_not_found', $this->errorCode());
        $this->client->request('GET', '/api/v1/admin/member-groups/unknown');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('member_group_not_found', $this->errorCode());
        self::assertSame(2, $this->rows('member_group'));
    }

    public function testAGroupSurveyReachesTheGroupAsItIsNow(): void
    {
        $admin = $this->admin();
        $alice = $this->createUser('alice@example.org', displayName: 'Alice');
        $bob = $this->createUser('bob@example.org', displayName: 'Bob');
        $banned = $this->createUser('banned@example.org', displayName: 'Banni');
        $outsider = $this->createUser('outsider@example.org', displayName: 'Dehors');
        $banned->ban('Spam', new \DateTimeImmutable('2026-06-01T10:00:00+00:00'));
        $this->entityManager->flush();

        $this->loginAs($admin);
        $groupId = $this->newGroup('Staff ArchiLAN 4', [$alice, $banned]);
        $surveyId = $this->publishedSurvey(['audience' => 'group', 'audienceGroupId' => $groupId]);
        $survey = $this->survey($surveyId);
        self::assertSame('group', $survey['audience']);
        self::assertSame($groupId, $survey['audienceGroupId']);
        self::assertSame(1, $survey['audienceSize'], 'The banned account is in the group, not in the audience.');
        self::assertSame(['Alice'], $this->audienceNames($surveyId));

        // Bob joins after the publication: he is in the audience. Alice leaves: she is out.
        $this->client->request('PUT', '/api/v1/admin/member-groups/'.$groupId.'/members/'.$bob->getId());
        self::assertResponseStatusCodeSame(204);
        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$groupId.'/members/'.$alice->getId());
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['Bob'], $this->audienceNames($surveyId));

        $audience = self::getContainer()->get(SurveyAudienceQueryInterface::class);
        self::assertInstanceOf(SurveyAudienceQueryInterface::class, $audience);
        $scope = new SurveyScope(SurveyAudience::Group, null, [], $groupId);
        self::assertTrue($audience->includes($scope, $bob->getId()));
        self::assertFalse($audience->includes($scope, $alice->getId()));
        self::assertFalse($audience->includes($scope, $banned->getId()));
        self::assertSame([$bob->getId()], array_column($audience->unanswered($scope, $surveyId), 'userId'));
        self::assertSame(0, $audience->size(new SurveyScope(SurveyAudience::Group, null, [], null)), 'A group audience without its group reaches nobody.');

        $this->loginAs($bob);
        $this->client->request('GET', '/api/v1/surveys/'.$surveyId.'/my-response');
        self::assertResponseIsSuccessful();
        $this->loginAs($outsider);
        $this->client->request('GET', '/api/v1/surveys/'.$surveyId.'/my-response');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('survey_not_eligible', $this->errorCode());
    }

    public function testAGroupAudienceNeedsAnExistingGroupAndACommunitySurvey(): void
    {
        $this->loginAs($this->admin());
        $groupId = $this->newGroup('Staff', []);
        $eventId = $this->eventId();

        $refusals = [
            ['/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'group'], 'survey_audience_group_invalid'],
            ['/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'group', 'audienceGroupId' => 'unknown'], 'survey_audience_group_invalid'],
            ['/api/v1/admin/events/'.$eventId.'/surveys', ['title' => 'T', 'audience' => 'group', 'audienceGroupId' => $groupId], 'survey_audience_invalid'],
        ];
        foreach ($refusals as [$url, $body, $code]) {
            $this->client->jsonRequest('POST', $url, $body);
            self::assertResponseStatusCodeSame(422, $code);
            self::assertSame($code, $this->errorCode());
        }
        self::assertSame(0, $this->rows('survey'));

        // Another audience drops the group sent with it; a draft moves to a group audience with its group.
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'T', 'audience' => 'members', 'audienceGroupId' => $groupId]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        self::assertNull($this->survey($id)['audienceGroupId']);
        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$id, ['audience' => 'group']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('survey_audience_group_invalid', $this->errorCode());
        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$id, ['audience' => 'group', 'audienceGroupId' => $groupId]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($groupId, $this->survey($id)['audienceGroupId']);
    }

    public function testThePublishedGroupIsFixedAndKeepsItsGroup(): void
    {
        $this->loginAs($this->admin());
        $groupId = $this->newGroup('Staff', []);
        $otherId = $this->newGroup('Autre', []);
        $unusedId = $this->newGroup('Libre', []);
        $surveyId = $this->publishedSurvey(['audience' => 'group', 'audienceGroupId' => $groupId]);

        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$surveyId, ['audienceGroupId' => $otherId]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('survey_locked_field', $this->errorCode());
        $this->client->jsonRequest('PATCH', '/api/v1/admin/surveys/'.$surveyId, ['audienceGroupId' => $groupId, 'title' => 'Nouveau titre']);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$groupId);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('member_group_in_use', $this->errorCode());
        // A draft does not hold its group: the group goes.
        $this->client->jsonRequest('POST', '/api/v1/admin/surveys', ['title' => 'Brouillon', 'audience' => 'group', 'audienceGroupId' => $unusedId]);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('DELETE', '/api/v1/admin/member-groups/'.$unusedId);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(2, $this->rows('member_group'));
    }

    public function testEveryGroupRouteIsForAdmins(): void
    {
        $this->client->request('GET', '/api/v1/admin/member-groups');
        self::assertResponseStatusCodeSame(401);
        $member = $this->createUser('member@example.org');
        $this->loginAs($member);
        $this->client->request('GET', '/api/v1/admin/member-groups');
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => 'Moi']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('PUT', '/api/v1/admin/member-groups/any/members/'.$member->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->rows('member_group'));
    }

    private function admin(): User
    {
        $existing = $this->entityManager->getRepository(User::class)->findOneBy(['displayName' => 'Jean']);

        return $existing ?? $this->createUser('admin@example.org', ['ROLE_USER', 'ROLE_ADMIN'], 'Jean');
    }

    /** @param list<User> $members */
    private function newGroup(string $name, array $members): string
    {
        $this->client->jsonRequest('POST', '/api/v1/admin/member-groups', ['name' => $name]);
        self::assertResponseStatusCodeSame(201);
        $id = $this->createdId();
        foreach ($members as $member) {
            $this->client->request('PUT', '/api/v1/admin/member-groups/'.$id.'/members/'.$member->getId());
            self::assertResponseStatusCodeSame(204);
        }

        return $id;
    }

    private function eventId(): string
    {
        return $this->createEvent(
            'ArchiLAN 4',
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

    /** @return array<mixed> */
    private function group(string $id): array
    {
        $this->client->request('GET', '/api/v1/admin/member-groups/'.$id);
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
