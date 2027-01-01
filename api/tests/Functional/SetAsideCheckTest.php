<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\User;
use App\Sessions\Domain\Entity\Session;
use App\Sessions\Domain\Entity\SessionPlayersSnapshot;
use App\Sessions\Domain\Entity\SessionSlot;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;
use App\Sessions\Domain\Entity\SlotCoPlayer;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;

/**
 * Story 9.62: a player of a slot sets its checks aside; whoever reads the slot sees them; a check done after all
 * leaves the list. Story 9.63: the locations excluded at generation are set aside once by the site.
 */
final class SetAsideCheckTest extends FunctionalTestCase
{
    public function testTheOwnerSetsACheckAsideAndTakesItBack(): void
    {
        $session = $this->createSession('run-aside-own');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asideown');
        $this->loginAs($alice);

        $this->client->jsonRequest('PUT', $this->url($session, 2, 77), ['locationName' => 'Shop Item 3']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([['locationId' => 77, 'locationName' => 'Shop Item 3', 'origin' => 'player']], $this->listed($session, 2));

        $this->client->jsonRequest('DELETE', $this->url($session, 2, 77));
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->listed($session, 2));
    }

    public function testSettingAsideTwiceAndResumingANonSetAsideCheckAreNoOps(): void
    {
        $session = $this->createSession('run-aside-idem');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asideidem');
        $this->loginAs($alice);

        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);
        self::assertResponseStatusCodeSame(204);
        $this->client->jsonRequest('DELETE', $this->url($session, 2, 999));
        self::assertResponseStatusCodeSame(204);

        self::assertSame([['locationId' => 5, 'locationName' => 'Chest', 'origin' => 'player']], $this->listed($session, 2));
    }

    public function testALocationIdBeyond32BitsIsKept(): void
    {
        $session = $this->createSession('run-aside-bigint');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asidebig');
        $this->loginAs($alice);

        $this->client->jsonRequest('PUT', $this->url($session, 2, 8_000_000_001), ['locationName' => 'Far away']);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([['locationId' => 8_000_000_001, 'locationName' => 'Far away', 'origin' => 'player']], $this->listed($session, 2));
    }

    public function testAnotherRegistrantReadsTheSlotButCannotWriteIt(): void
    {
        $session = $this->createSession('run-aside-other');
        [$alice, $bob] = $this->twoRegistrantsWithSlots($session, 'asideother');
        $this->loginAs($alice);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);
        self::assertResponseStatusCodeSame(204);

        $this->loginAs($bob);
        self::assertSame([['locationId' => 5, 'locationName' => 'Chest', 'origin' => 'player']], $this->listed($session, 2));

        $this->client->jsonRequest('PUT', $this->url($session, 2, 6), ['locationName' => 'Other']);
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('DELETE', $this->url($session, 2, 5));
        self::assertResponseStatusCodeSame(403);
    }

    public function testACoPlayerOfTheSlotCanWriteIt(): void
    {
        $session = $this->createSession('run-aside-coplayer');
        $this->entityManager->persist(SessionSlot::create(bin2hex(random_bytes(16)), $session->getId(), 'owner-key', 'game-1', 'Slot2', 1, 'slot-shared'));
        $coPlayer = $this->createUser('aside-coplayer@example.org', ['ROLE_USER'], 'CoPlayer');
        $this->entityManager->persist(SlotCoPlayer::create(bin2hex(random_bytes(16)), 'slot-shared', $coPlayer->getId(), new \DateTimeImmutable()));
        $this->createPlayersSnapshot($session->getId(), [2 => 'Slot2']);
        $this->loginAs($coPlayer);

        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);

        self::assertResponseStatusCodeSame(204);
    }

    public function testAnOutsiderCanNeitherReadNorWrite(): void
    {
        $session = $this->createSession('run-aside-outsider');
        $this->twoRegistrantsWithSlots($session, 'asideoutsider');
        $this->loginAs($this->createUser('aside-outsider@example.org', ['ROLE_USER'], 'Outsider'));

        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/slots/2/set-aside-checks', $session->getId()));
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);
        self::assertResponseStatusCodeSame(403);
        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/set-aside-check-counts', $session->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAnonymousCallerIsAskedToLogIn(): void
    {
        $session = $this->createSession('run-aside-anon');

        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/slots/2/set-aside-checks', $session->getId()));

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnUnknownSessionIsNotFound(): void
    {
        $this->loginAs($this->createUser('aside-404@example.org', ['ROLE_USER'], 'Nobody'));

        $this->client->jsonRequest('PUT', '/api/v1/sessions/no-such-session/slots/2/set-aside-checks/5', ['locationName' => 'Chest']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAMissingOrEmptyNameIsRefused(): void
    {
        $session = $this->createSession('run-aside-name');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asidename');
        $this->loginAs($alice);

        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), []);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => '   ']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheCountsGoByArchipelagoSlotNumber(): void
    {
        $session = $this->createSession('run-aside-counts');
        [$alice, $bob] = $this->twoRegistrantsWithSlots($session, 'asidecounts');
        $this->loginAs($alice);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 5), ['locationName' => 'Chest']);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 6), ['locationName' => 'Shop']);

        $this->loginAs($bob);
        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/set-aside-check-counts', $session->getId()));
        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"counts":{"2":2}}', $this->client->getInternalResponse()->getContent());
    }

    public function testTheCountsOfASessionWithoutAnyAreAnEmptyObject(): void
    {
        $session = $this->createSession('run-aside-nocounts');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asidenocounts');
        $this->loginAs($alice);

        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/set-aside-check-counts', $session->getId()));

        self::assertResponseStatusCodeSame(200);
        self::assertSame('{"counts":{}}', $this->client->getInternalResponse()->getContent());
    }

    public function testACheckDoneAfterAllLeavesTheListOnTheNextReachabilityPush(): void
    {
        $session = $this->createSession('run-aside-prune');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asideprune');
        $this->loginAs($alice);
        foreach ([5 => 'Chest', 6 => 'Shop', 7 => 'Hidden'] as $id => $name) {
            $this->client->jsonRequest('PUT', $this->url($session, 2, $id), ['locationName' => $name]);
        }

        $this->client->request(
            'POST',
            sprintf('/api/v1/internal/sessions/%s/slots/2/reachable-push', $session->getId()),
            [],
            [],
            ['HTTP_X_INTERNAL_SECRET' => 'test-runner-secret', 'CONTENT_TYPE' => 'application/json'],
            json_encode([
                'reachable_unchecked' => [['id' => 6, 'name' => 'Shop']],
                'reachable_checked' => [['id' => 5, 'name' => 'Chest']],
                'checked_unreachable' => [['id' => 7, 'name' => 'Hidden']],
                'counts' => ['reachable_now' => 1],
            ], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(200);

        self::assertSame([['locationId' => 6, 'locationName' => 'Shop', 'origin' => 'player']], $this->listed($session, 2));
    }

    public function testTheExcludedLocationsAreSetAsideOnceOnTheFirstPush(): void
    {
        // Story 9.63: the tracker lists what the generation excluded, groups resolved; the site sets it aside once.
        $session = $this->createSession('run-aside-seed');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asideseed');
        $this->loginAs($alice);
        $this->client->jsonRequest('PUT', $this->url($session, 2, 12), ['locationName' => 'Cave']);

        $this->pushReachability($session, [
            'reachable_checked' => [['id' => 11, 'name' => 'Done Shrine']],
            'excluded_locations' => [
                ['id' => 11, 'name' => 'Done Shrine'],
                ['id' => 12, 'name' => 'Cave'],
                ['id' => 13, 'name' => 'Pit'],
                ['id' => -1, 'name' => 'Broken'],
            ],
        ]);

        // Done ones are skipped, a player's own row keeps its origin.
        self::assertSame([
            ['locationId' => 12, 'locationName' => 'Cave', 'origin' => 'player'],
            ['locationId' => 13, 'locationName' => 'Pit', 'origin' => 'excluded'],
        ], $this->listed($session, 2));

        // Taken back by the player, it stays taken back on the next push.
        $this->client->jsonRequest('DELETE', $this->url($session, 2, 13));
        self::assertResponseStatusCodeSame(204);
        $this->pushReachability($session, ['excluded_locations' => [['id' => 13, 'name' => 'Pit']]]);

        self::assertSame([['locationId' => 12, 'locationName' => 'Cave', 'origin' => 'player']], $this->listed($session, 2));
    }

    public function testAPushFromAnOlderImageSeedsNothingAndLeavesTheSlotToSeed(): void
    {
        $session = $this->createSession('run-aside-old');
        [$alice] = $this->twoRegistrantsWithSlots($session, 'asideold');
        $this->loginAs($alice);

        $this->pushReachability($session, ['reachable_unchecked' => [['id' => 13, 'name' => 'Pit']]]);
        self::assertSame([], $this->listed($session, 2));

        $this->pushReachability($session, ['excluded_locations' => [['id' => 13, 'name' => 'Pit']]]);
        self::assertSame([['locationId' => 13, 'locationName' => 'Pit', 'origin' => 'excluded']], $this->listed($session, 2));
    }

    /**
     * Story 9.63 review: two pushes of the same slot at once both see it unseeded. The one that loses the race writes
     * nothing and raises nothing, nor does a player's row written meanwhile: the entity manager stays open.
     */
    public function testASeedLosingTheRaceWritesNothingAndKeepsTheEntityManagerOpen(): void
    {
        $repository = self::getContainer()->get(SetAsideCheckRepositoryInterface::class);
        self::assertInstanceOf(SetAsideCheckRepositoryInterface::class, $repository);
        $now = new \DateTimeImmutable();
        $repository->save(SetAsideCheck::create('s-race', 2, 12, 'Cave', 'user-1', $now));

        $repository->seed(new SetAsideSeed('s-race', 2, $now), [
            SetAsideCheck::createExcluded('s-race', 2, 12, 'Cave', $now),
            SetAsideCheck::createExcluded('s-race', 2, 13, 'Pit', $now),
        ]);
        $repository->seed(new SetAsideSeed('s-race', 2, $now), [SetAsideCheck::createExcluded('s-race', 2, 14, 'Tower', $now)]);

        self::assertTrue($this->entityManager->isOpen());
        self::assertTrue($repository->isSeeded('s-race', 2));
        $this->entityManager->clear();
        self::assertSame(
            ['Cave' => 'player', 'Pit' => 'excluded'],
            array_column(array_map(
                static fn (SetAsideCheck $check): array => ['name' => $check->getLocationName(), 'origin' => $check->getOrigin()],
                $repository->findBySlot('s-race', 2),
            ), 'origin', 'name'),
        );
    }

    /**
     * Story 9.62 review: two requests setting the same check aside at once both find nothing; the second write is a
     * no-op, not a unique violation and a 500.
     */
    public function testASecondWriteOfTheSameCheckIsANoOp(): void
    {
        $repository = self::getContainer()->get(SetAsideCheckRepositoryInterface::class);
        self::assertInstanceOf(SetAsideCheckRepositoryInterface::class, $repository);
        $now = new \DateTimeImmutable();

        $repository->save(SetAsideCheck::create('s-twice', 1, 7, 'Cave', 'user-1', $now));
        $repository->save(SetAsideCheck::create('s-twice', 1, 7, 'Cave (again)', 'user-2', $now));

        self::assertTrue($this->entityManager->isOpen());
        $this->entityManager->clear();
        $checks = $repository->findBySlot('s-twice', 1);
        self::assertCount(1, $checks);
        self::assertSame('user-1', $checks[0]->getSetAsideBy());
    }

    private function url(Session $session, int $slotIndex, int $locationId): string
    {
        return sprintf('/api/v1/sessions/%s/slots/%d/set-aside-checks/%d', $session->getId(), $slotIndex, $locationId);
    }

    /**
     * @return mixed the `checks` list the slot answers with
     */
    private function listed(Session $session, int $slotIndex): mixed
    {
        $this->client->jsonRequest('GET', sprintf('/api/v1/sessions/%s/slots/%d/set-aside-checks', $session->getId(), $slotIndex));
        self::assertResponseStatusCodeSame(200);

        return $this->decodedJsonResponse()['checks'] ?? null;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function pushReachability(Session $session, array $result): void
    {
        $this->client->request(
            'POST',
            sprintf('/api/v1/internal/sessions/%s/slots/2/reachable-push', $session->getId()),
            [],
            [],
            ['HTTP_X_INTERNAL_SECRET' => 'test-runner-secret', 'CONTENT_TYPE' => 'application/json'],
            json_encode($result + ['counts' => ['reachable_now' => 0]], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(200);
    }

    private function createSession(string $id): Session
    {
        $session = Session::create($id, 'evt-001', new \DateTimeImmutable());
        $this->entityManager->persist($session);
        $this->entityManager->flush();

        return $session;
    }

    /**
     * Alice holds Archipelago slot 2 and Bob slot 3, both registered to the event (as in `PlayerStateTest`).
     *
     * @return array{0: User, 1: User}
     */
    private function twoRegistrantsWithSlots(Session $session, string $tag): array
    {
        $alice = $this->createUser($tag.'-alice@example.org', ['ROLE_USER'], 'Alice');
        $bob = $this->createUser($tag.'-bob@example.org', ['ROLE_USER'], 'Bob');
        $now = new \DateTimeImmutable('2026-05-06T10:00:00+00:00');
        $slotOrder = 0;
        foreach ([$alice, $bob] as $user) {
            $registration = $this->createRegistration('evt-001', $user->getId());
            $registration->confirm($now);
            $this->entityManager->persist(SessionSlot::create(bin2hex(random_bytes(16)), $session->getId(), $registration->getId(), 'game-'.$slotOrder, 'Slot'.$slotOrder, $slotOrder));
            ++$slotOrder;
        }
        $this->entityManager->flush();
        $this->createPlayersSnapshot($session->getId(), [1 => 'Bridge', 2 => 'Slot0', 3 => 'Slot1']);

        return [$alice, $bob];
    }

    /**
     * @param array<int, string> $apSlotNames Archipelago slot number => generated slot name
     */
    private function createPlayersSnapshot(string $sessionId, array $apSlotNames): void
    {
        $slots = [];
        foreach ($apSlotNames as $apSlot => $slotName) {
            $slots[$apSlot] = ['slot_name' => $slotName, 'checks_done' => 0, 'checks_total' => 0];
        }
        $this->entityManager->persist(new SessionPlayersSnapshot($sessionId, ['slots' => $slots], new \DateTimeImmutable()));
        $this->entityManager->flush();
    }
}
