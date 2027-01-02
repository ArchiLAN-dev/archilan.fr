<?php

declare(strict_types=1);

namespace App\Sessions\Domain\Repository;

use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Entity\SetAsideSeed;

interface SetAsideCheckRepositoryInterface
{
    /**
     * @return list<SetAsideCheck> sorted by location name
     */
    public function findBySlot(string $sessionId, int $slotIndex): array;

    public function find(string $sessionId, int $slotIndex, int $locationId): ?SetAsideCheck;

    /**
     * @return array<int, int> slot number => how many checks it has set aside, slots without any left out
     */
    public function countBySession(string $sessionId): array;

    /** Adds the check; one already set aside stays as it is, even when another request wrote it a moment before. */
    public function save(SetAsideCheck $check): void;

    public function remove(SetAsideCheck $check): void;

    /**
     * Story 9.63: whether the slot's excluded locations were already set aside once.
     */
    public function isSeeded(string $sessionId, int $slotIndex): bool;

    /**
     * Story 9.63: stores the excluded checks and the mark that the slot is seeded, in one unit of work.
     *
     * @param list<SetAsideCheck> $checks
     */
    public function seed(SetAsideSeed $seed, array $checks): void;
}
