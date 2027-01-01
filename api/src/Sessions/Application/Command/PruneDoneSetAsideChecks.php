<?php

declare(strict_types=1);

namespace App\Sessions\Application\Command;

use App\Sessions\Application\Support\DoneLocationIds;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;

/**
 * A check set aside and done after all is no longer set aside (story 9.62).
 *
 * Fed by the reachability result the bridge pushes after each check: it is the only place the API learns which
 * locations are done. A slot sets few checks aside, so its rows are read and matched here rather than the done list,
 * which runs into the thousands, being sent to the database.
 */
final readonly class PruneDoneSetAsideChecks
{
    public function __construct(private SetAsideCheckRepositoryInterface $checks)
    {
    }

    /**
     * @param array<mixed> $reachability the raw result pushed by the bridge
     */
    public function prune(string $sessionId, int $slotIndex, array $reachability): void
    {
        $done = DoneLocationIds::from($reachability);
        if ([] === $done) {
            return;
        }

        foreach ($this->checks->findBySlot($sessionId, $slotIndex) as $check) {
            if (isset($done[$check->getLocationId()])) {
                $this->checks->remove($check);
            }
        }
    }
}
