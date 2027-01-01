<?php

declare(strict_types=1);

namespace App\Sessions\Application\Service;

use App\Sessions\Application\Command\PruneDoneSetAsideChecks;
use App\Sessions\Application\Command\SeedExcludedSetAsideChecks;
use App\Sessions\Application\Port\PublicReachabilitySnapshotsInterface;
use Psr\Log\LoggerInterface;

/**
 * What the API keeps of a reachability push from the bridge: the public snapshot (story 27.13), the excluded
 * locations set aside once (story 9.63), and the set-aside checks done after all dropped (story 9.62).
 */
final readonly class ReachablePushRecorder
{
    public function __construct(
        private PublicReachabilitySnapshotsInterface $publicSnapshots,
        private SeedExcludedSetAsideChecks $seedExcluded,
        private PruneDoneSetAsideChecks $pruneSetAside,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<mixed> $reachability the raw result pushed by the bridge
     * @param array<mixed> $publicView   the player's view without the spheres
     */
    public function record(string $sessionId, int $slotIndex, array $reachability, array $publicView): void
    {
        $this->publicSnapshots->record($sessionId, $slotIndex, $publicView);

        // The set-aside upkeep never costs the push its snapshot (story 9.62 review): a pruning that fails is caught
        // up on the next push, and the bridge must not get a 500 for a push already recorded.
        try {
            $this->pruneSetAside->prune($sessionId, $slotIndex, $reachability);
        } catch (\Throwable $e) {
            $this->logger->warning('sessions.set_aside.prune_failed', [
                'sessionId' => $sessionId,
                'slotIndex' => $slotIndex,
                'error' => $e->getMessage(),
            ]);
        }

        // A set-aside nicety, last: it never costs the snapshot nor the pruning.
        try {
            $this->seedExcluded->seed($sessionId, $slotIndex, $reachability);
        } catch (\Throwable $e) {
            $this->logger->warning('sessions.set_aside.seed_failed', [
                'sessionId' => $sessionId,
                'slotIndex' => $slotIndex,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
