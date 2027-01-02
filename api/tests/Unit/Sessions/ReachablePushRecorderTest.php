<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Application\Command\PruneDoneSetAsideChecks;
use App\Sessions\Application\Command\SeedExcludedSetAsideChecks;
use App\Sessions\Application\Port\PublicReachabilitySnapshotsInterface;
use App\Sessions\Application\Service\ReachablePushRecorder;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Story 9.63: seeding the excluded checks never costs the public snapshot nor the pruning.
 */
final class ReachablePushRecorderTest extends TestCase
{
    public function testAFailedSeedingIsLoggedAndThePushStillRecorded(): void
    {
        $snapshots = $this->createMock(PublicReachabilitySnapshotsInterface::class);
        $snapshots->expects(self::once())->method('record')->with('s-1', 2, ['public' => true]);
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->method('isSeeded')->willThrowException(new \RuntimeException('db down'));
        $repository->expects(self::once())->method('findBySlot')->willReturn([]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('sessions.set_aside.seed_failed', self::callback(
            static fn (array $context): bool => 'db down' === $context['error'],
        ));

        new ReachablePushRecorder(
            $snapshots,
            new SeedExcludedSetAsideChecks($repository, new MockClock(), new NullLogger()),
            new PruneDoneSetAsideChecks($repository),
            $logger,
        )->record('s-1', 2, ['excluded_locations' => [], 'reachable_checked' => [['id' => 5]]], ['public' => true]);
    }

    /** Story 9.62 review: a pruning that fails costs the bridge no 500, and the seeding still runs. */
    public function testAFailedPruningIsLoggedAndThePushStillRecorded(): void
    {
        $snapshots = $this->createMock(PublicReachabilitySnapshotsInterface::class);
        $snapshots->expects(self::once())->method('record');
        $repository = $this->createMock(SetAsideCheckRepositoryInterface::class);
        $repository->method('findBySlot')->willThrowException(new \RuntimeException('db down'));
        $repository->expects(self::once())->method('isSeeded')->willReturn(true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('sessions.set_aside.prune_failed', self::callback(
            static fn (array $context): bool => 'db down' === $context['error'],
        ));

        new ReachablePushRecorder(
            $snapshots,
            new SeedExcludedSetAsideChecks($repository, new MockClock(), new NullLogger()),
            new PruneDoneSetAsideChecks($repository),
            $logger,
        )->record('s-1', 2, ['excluded_locations' => [], 'reachable_checked' => [['id' => 5]]], ['public' => true]);
    }
}
