<?php

declare(strict_types=1);

namespace App\Sessions\Application\Command;

use App\Sessions\Application\Support\DoneLocationIds;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use Psr\Clock\ClockInterface;

/**
 * The locations the generation excluded are set aside once per slot (story 9.63).
 *
 * The bridge's tracker rebuilds the slot's world and lists them under `excluded_locations`, groups resolved: the
 * API cannot, as it never reads the player's YAML. A push without the key comes from an older image and seeds
 * nothing, so a later relaunch on a newer image still gets its first full push. Once seeded, a slot is never seeded
 * again: an excluded check the player took back stays taken back.
 */
final readonly class SeedExcludedSetAsideChecks
{
    public function __construct(
        private SetAsideCheckRepositoryInterface $checks,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<mixed> $reachability the raw result pushed by the bridge
     */
    public function seed(string $sessionId, int $slotIndex, array $reachability): void
    {
        $excluded = $reachability['excluded_locations'] ?? null;
        if (!\is_array($excluded) || $this->checks->isSeeded($sessionId, $slotIndex)) {
            return;
        }

        $now = $this->clock->now();
        $done = DoneLocationIds::from($reachability);
        $taken = [];
        foreach ($this->checks->findBySlot($sessionId, $slotIndex) as $check) {
            $taken[$check->getLocationId()] = true;
        }

        $created = [];
        foreach ($excluded as $entry) {
            $id = \is_array($entry) ? ($entry['id'] ?? null) : null;
            $name = \is_array($entry) ? ($entry['name'] ?? null) : null;
            if (!\is_int($id) || !\is_string($name) || isset($done[$id]) || isset($taken[$id])) {
                continue;
            }
            try {
                $created[] = SetAsideCheck::createExcluded($sessionId, $slotIndex, $id, $name, $now);
            } catch (\DomainException) {
                continue;
            }
            $taken[$id] = true;
        }

        $this->checks->seed(new SetAsideSeed($sessionId, $slotIndex, $now), $created);
    }
}
