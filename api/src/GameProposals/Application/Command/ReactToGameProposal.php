<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Entity\GameProposalReaction;
use App\GameProposals\Domain\Repository\GameProposalReactionRepositoryInterface;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use Psr\Clock\ClockInterface;

/**
 * Story 57.4: a registrant votes for a proposed game (approval vote: as many games as they like) or withdraws the
 * vote, and says apart from that whether they already own it. Both are idempotent and open while the vote is.
 */
final readonly class ReactToGameProposal
{
    public function __construct(
        private EventRepositoryInterface $events,
        private RegistrationRepositoryInterface $registrations,
        private GameProposalRepositoryInterface $proposals,
        private GameProposalReactionRepositoryInterface $reactions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws NotFoundException  when the proposal does not exist, is withdrawn or is of another event
     * @throws ForbiddenException when the member is not registered
     * @throws ConflictException  when the vote is over
     */
    public function vote(string $eventId, string $proposalId, string $userId, bool $voted): void
    {
        $now = $this->clock->now();
        $reaction = $this->reactionOf($eventId, $proposalId, $userId, $now);
        $reaction->vote($voted, $now);
        $this->reactions->save($reaction);
    }

    /**
     * @throws NotFoundException  when the proposal does not exist, is withdrawn or is of another event
     * @throws ForbiddenException when the member is not registered
     * @throws ConflictException  when the vote is over
     */
    public function own(string $eventId, string $proposalId, string $userId, bool $owns): void
    {
        $now = $this->clock->now();
        $reaction = $this->reactionOf($eventId, $proposalId, $userId, $now);
        $reaction->own($owns, $now);
        $this->reactions->save($reaction);
    }

    private function reactionOf(string $eventId, string $proposalId, string $userId, \DateTimeImmutable $now): GameProposalReaction
    {
        $proposal = $this->proposals->find($proposalId);
        if (null === $proposal || $proposal->getEventId() !== $eventId || !$proposal->isActive()) {
            throw new NotFoundException('Proposition introuvable.', 'game_proposal_not_found');
        }
        ProposeGame::assertCanTakePart($this->events, $this->registrations, $eventId, $userId, $now);

        return $this->reactions->find($proposalId, $userId) ?? GameProposalReaction::none($proposalId, $userId, $now);
    }
}
