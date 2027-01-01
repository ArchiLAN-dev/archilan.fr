<?php

declare(strict_types=1);

namespace App\Sessions\Application\Command;

use App\Sessions\Application\Support\SetAsideCheckAccess;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;

/**
 * A player takes back a check they had set aside (story 9.62). Idempotent: a check not set aside is left alone.
 */
final readonly class ResumeSetAsideCheck
{
    public function __construct(
        private SetAsideCheckAccess $access,
        private SetAsideCheckRepositoryInterface $checks,
    ) {
    }

    /**
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user does not play the slot
     */
    public function resume(string $userId, bool $isAdmin, string $sessionId, int $slotIndex, int $locationId): void
    {
        $this->access->assertCanWrite($userId, $isAdmin, $sessionId, $slotIndex);

        $check = $this->checks->find($sessionId, $slotIndex, $locationId);
        if ($check instanceof SetAsideCheck) {
            $this->checks->remove($check);
        }
    }
}
