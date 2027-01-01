<?php

declare(strict_types=1);

namespace App\Sessions\Application\Support;

use App\Sessions\Application\Query\SessionQuery;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;

/**
 * Who may read and change the checks set aside on a slot (story 9.62). The rules are the hints' ones
 * (`PlayerStateController`): a player of the slot writes, co-players included; whoever may read the slot reads,
 * which on an event is every active registrant (story 53.9). Admins pass.
 */
final readonly class SetAsideCheckAccess
{
    public function __construct(private SessionQuery $sessions)
    {
    }

    /**
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user may not read the slot
     */
    public function assertCanRead(string $userId, bool $isAdmin, string $sessionId, int $slotIndex): void
    {
        $eventId = $this->eventIdOf($sessionId);
        if ($isAdmin || $this->sessions->doesUserOwnSlot($userId, $sessionId, $slotIndex)) {
            return;
        }
        if (!$this->sessions->isRegistrantOfEventSession($userId, $eventId, $sessionId)) {
            throw new ForbiddenException('Accès refusé.');
        }
    }

    /**
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user does not play the slot
     */
    public function assertCanWrite(string $userId, bool $isAdmin, string $sessionId, int $slotIndex): void
    {
        $this->eventIdOf($sessionId);
        if (!$isAdmin && !$this->sessions->doesUserOwnSlot($userId, $sessionId, $slotIndex)) {
            throw new ForbiddenException('Seuls les joueurs du slot peuvent mettre ses checks de côté.');
        }
    }

    /**
     * The session-level rule of the progress grid (`GET /sessions/{id}/players`).
     *
     * @throws NotFoundException  when the session is unknown
     * @throws ForbiddenException when the user takes no part in the session
     */
    public function assertCanReadSession(string $userId, bool $isAdmin, string $sessionId): void
    {
        $eventId = $this->eventIdOf($sessionId);
        if (!$isAdmin && !$this->sessions->isUserAuthorizedForSession($userId, $eventId, $sessionId)) {
            throw new ForbiddenException('Accès refusé.');
        }
    }

    /**
     * @throws NotFoundException when the session is unknown
     */
    private function eventIdOf(string $sessionId): string
    {
        $session = $this->sessions->findById($sessionId);
        if (null === $session) {
            throw new NotFoundException('Session introuvable.', 'not_found');
        }

        return $session['eventId'];
    }
}
