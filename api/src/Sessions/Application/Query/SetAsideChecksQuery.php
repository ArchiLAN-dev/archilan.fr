<?php

declare(strict_types=1);

namespace App\Sessions\Application\Query;

use App\Sessions\Application\Support\SetAsideCheckAccess;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;

/**
 * The checks set aside on a slot, and how many each slot of a session has (story 9.62).
 */
final readonly class SetAsideChecksQuery
{
    public function __construct(
        private SetAsideCheckAccess $access,
        private SetAsideCheckRepositoryInterface $checks,
    ) {
    }

    /**
     * @return list<array{locationId: int, locationName: string, origin: string}> sorted by name; origin `player` or `excluded` (story 9.63)
     *
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user may not read the slot
     */
    public function forSlot(string $userId, bool $isAdmin, string $sessionId, int $slotIndex): array
    {
        $this->access->assertCanRead($userId, $isAdmin, $sessionId, $slotIndex);

        $rows = [];
        foreach ($this->checks->findBySlot($sessionId, $slotIndex) as $check) {
            $rows[] = ['locationId' => $check->getLocationId(), 'locationName' => $check->getLocationName(), 'origin' => $check->getOrigin()];
        }

        return $rows;
    }

    /**
     * @return array<int, int> Archipelago slot number, the key of the players push => checks set aside
     *
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user takes no part in the session
     */
    public function countsForSession(string $userId, bool $isAdmin, string $sessionId): array
    {
        $this->access->assertCanReadSession($userId, $isAdmin, $sessionId);

        return $this->checks->countBySession($sessionId);
    }
}
