<?php

declare(strict_types=1);

namespace App\Sessions\Application\Command;

use App\Sessions\Application\Support\SetAsideCheckAccess;
use App\Sessions\Domain\Entity\SetAsideCheck;
use App\Sessions\Domain\Repository\SetAsideCheckRepositoryInterface;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use Psr\Clock\ClockInterface;

/**
 * A player sets a check of their slot aside (story 9.62). Idempotent: a check already set aside stays as it is.
 *
 * Nothing here looks at what the location holds - refusing, or warning about, a check that hides a progression item
 * would hand the player a free hint.
 */
final readonly class SetCheckAside
{
    public function __construct(
        private SetAsideCheckAccess $access,
        private SetAsideCheckRepositoryInterface $checks,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws NotFoundException   when the session is unknown
     * @throws ForbiddenException  when the user does not play the slot
     * @throws ValidationException when the location is malformed
     */
    public function setAside(string $userId, bool $isAdmin, string $sessionId, int $slotIndex, int $locationId, string $locationName): void
    {
        $this->access->assertCanWrite($userId, $isAdmin, $sessionId, $slotIndex);

        if (null !== $this->checks->find($sessionId, $slotIndex, $locationId)) {
            return;
        }

        try {
            $check = SetAsideCheck::create($sessionId, $slotIndex, $locationId, $locationName, $userId, $this->clock->now());
        } catch (\DomainException $e) {
            throw new ValidationException(sprintf('Un check mis de côté a un nom de 1 à %d caractères.', SetAsideCheck::MAX_LOCATION_NAME_LENGTH), [], $e->getMessage());
        }

        $this->checks->save($check);
    }
}
