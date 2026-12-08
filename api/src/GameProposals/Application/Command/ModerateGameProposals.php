<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Entity\GameProposal;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use App\Shared\Application\Support\PublicPagesRevalidation;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.6: the admin keeps the list clean: takes an off-topic proposal out with a short reason its author sees
 * (its votes no longer count, it leaves the programme), and closes the proposals while the vote goes on.
 */
final readonly class ModerateGameProposals
{
    public function __construct(
        private EventRepositoryInterface $events,
        private GameProposalRepositoryInterface $proposals,
        private ClockInterface $clock,
        private PublicPagesRevalidation $publicPages,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException   when the proposal is not of this event
     * @throws ValidationException when the reason is empty or too long
     * @throws ConflictException   when the proposal is already out, or retained
     */
    public function remove(string $eventId, string $proposalId, string $reason): void
    {
        $proposal = $this->proposals->find($proposalId);
        if (null === $proposal || $proposal->getEventId() !== $eventId) {
            throw new NotFoundException('Proposition introuvable.', 'game_proposal_not_found');
        }

        try {
            $proposal->removeByAdmin($reason, $this->clock->now());
        } catch (\DomainException $exception) {
            if ('game_proposal_removal_reason_invalid' === $exception->getMessage()) {
                $message = sprintf('Indiquez un motif court (%d caractères au plus).', GameProposal::REMOVAL_REASON_MAX_LENGTH);

                throw new ValidationException($message, ['reason' => [$message]], 'game_proposal_removal_reason_invalid');
            }
            if ('game_proposal_retained' === $exception->getMessage()) {
                throw new ConflictException('Ce jeu est au programme : retirez-le d\'abord des jeux retenus.', 'game_proposal_retained');
            }

            throw new ConflictException('Cette proposition n\'est plus dans la liste.', 'game_proposal_not_active');
        }

        $this->proposals->save($proposal);
        $this->publicPages->eventChanged($eventId);
        $this->logger->info('game_proposal.removed_by_admin', ['eventId' => $eventId, 'proposalId' => $proposalId]);
    }

    /**
     * @throws NotFoundException when the event has no vote on its games
     */
    public function closeProposals(string $eventId, bool $closed): void
    {
        $event = $this->events->findById($eventId);
        if (null === $event || !$event->isGameVoteEnabled()) {
            throw new NotFoundException('Pas de vote sur les jeux pour cet événement.', 'game_vote_not_found');
        }

        $event->closeGameProposals($closed, $this->clock->now());
        $this->events->save($event);
        $this->publicPages->eventChanged($eventId);
        $this->logger->info('event.game_proposals_closed', ['eventId' => $eventId, 'closed' => $closed]);
    }
}
