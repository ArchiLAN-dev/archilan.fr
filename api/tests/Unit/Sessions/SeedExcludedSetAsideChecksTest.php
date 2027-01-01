<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Application\Command\SeedExcludedSetAsideChecks;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Story 9.63: the locations excluded at generation are set aside once per slot.
 */
final class SeedExcludedSetAsideChecksTest extends TestCase
{
    public function testAPushWithoutTheKeySeedsNothing(): void
    {
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->expects(self::never())->method('isSeeded');
        $repository->expects(self::never())->method('seed');

        $this->command($repository)->seed('s-1', 2, ['reachable_unchecked' => [['id' => 5, 'name' => 'Chest']]]);
    }

    public function testASeededSlotIsNeverSeededAgain(): void
    {
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->expects(self::once())->method('isSeeded')->with('s-1', 2)->willReturn(true);
        $repository->expects(self::never())->method('seed');

        $this->command($repository)->seed('s-1', 2, ['excluded_locations' => [['id' => 5, 'name' => 'Chest']]]);
    }

    public function testOnlyTheExcludedChecksLeftToDoAreCreated(): void
    {
        $seeded = null;
        $created = [];
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->method('isSeeded')->willReturn(false);
        $repository->method('findBySlot')->willReturn([SetAsideCheck::create('s-1', 2, 8, 'Mine', 'user-1', new \DateTimeImmutable())]);
        $repository->expects(self::once())->method('seed')->willReturnCallback(
            static function (SetAsideSeed $seed, array $checks) use (&$seeded, &$created): void {
                $seeded = $seed;
                $created = $checks;
            },
        );

        $this->command($repository)->seed('s-1', 2, [
            'reachable_checked' => [['id' => 5]],
            'checked_unreachable' => [['id' => 6]],
            'excluded_locations' => [
                ['id' => 5, 'name' => 'Done'],
                ['id' => 6, 'name' => 'Done too'],
                ['id' => 7, 'name' => 'Pit'],
                ['id' => 8, 'name' => 'Mine'],
                ['id' => 9, 'name' => '  '],
                ['id' => '10', 'name' => 'String id'],
                ['id' => 11],
                'not an entry',
                ['id' => 7, 'name' => 'Pit'],
            ],
        ]);

        self::assertInstanceOf(SetAsideSeed::class, $seeded);
        self::assertSame('2027-01-01T10:00:00+00:00', $seeded->getSeededAt()->format(\DATE_ATOM));
        self::assertCount(1, $created);
        self::assertInstanceOf(SetAsideCheck::class, $created[0]);
        self::assertSame(7, $created[0]->getLocationId());
        self::assertSame(SetAsideCheck::ORIGIN_EXCLUDED, $created[0]->getOrigin());
    }

    public function testAnEmptyListStillSeedsTheSlot(): void
    {
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->method('isSeeded')->willReturn(false);
        $repository->method('findBySlot')->willReturn([]);
        $repository->expects(self::once())->method('seed')->with(self::isInstanceOf(SetAsideSeed::class), []);

        $this->command($repository)->seed('s-1', 2, ['excluded_locations' => []]);
    }

    /** Story 9.63 review: a name the column cannot hold is skipped, and said so in the logs. */
    public function testANameTooLongIsSkippedAndLogged(): void
    {
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->method('isSeeded')->willReturn(false);
        $repository->method('findBySlot')->willReturn([]);
        $repository->expects(self::once())->method('seed')->with(self::isInstanceOf(SetAsideSeed::class), []);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('sessions.set_aside.excluded_skipped', self::callback(
            static fn (array $context): bool => 7 === ($context['locationId'] ?? null),
        ));

        $this->command($repository, $logger)->seed('s-1', 2, ['excluded_locations' => [['id' => 7, 'name' => str_repeat('x', 201)]]]);
    }

    private function command(SetAsideCheckRepositoryInterface $repository, ?LoggerInterface $logger = null): SeedExcludedSetAsideChecks
    {
        return new SeedExcludedSetAsideChecks($repository, new MockClock('2027-01-01T10:00:00+00:00'), $logger ?? new NullLogger());
    }
}
