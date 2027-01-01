<?php

declare(strict_types=1);

namespace App\Sessions\Domain\Repository;

use App\Sessions\Domain\Entity\SetAsideCheck;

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

    public function save(SetAsideCheck $check): void;

    public function remove(SetAsideCheck $check): void;
}
