<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Repository\GameProposalReactionRepositoryInterface;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.3: the author withdraws their proposal while the vote is open, as long as no other registrant votes for it
 * (story 57.4): the others' votes are not thrown away.
 */
final readonly class WithdrawGameProposal
{
    public function __construct(
        private EventRepositoryInterface $events,
        private RegistrationRepositoryInterface $registrations,
        private GameProposalRepositoryInterface $proposals,
        private GameProposalReactionRepositoryInterface $reactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException  when the proposal does not exist (or is not of this event)
     * @throws ForbiddenException when the member is not its author, or not registered
     * @throws ConflictException  when the vote is over, others vote for it, or the proposal is already withdrawn
     */
    public function withdraw(string $eventId, string $proposalId, string $userId): void
    {
        $proposal = $this->proposals->find($proposalId);
        if (null === $proposal || $proposal->getEventId() !== $eventId) {
            throw new NotFoundException('Proposition introuvable.', 'game_proposal_not_found');
        }

        $now = $this->clock->now();
        ProposeGame::assertCanTakePart($this->events, $this->registrations, $eventId, $userId, $now);

        if ($proposal->getProposedBy() === $userId && $this->reactions->hasOtherActiveVoter($proposalId, $eventId, $userId)) {
            throw new ConflictException('D\'autres inscrits ont voté pour ce jeu : il reste dans la liste.', 'game_proposal_has_votes');
        }

        try {
            $proposal->withdraw($userId, $now);
        } catch (\DomainException $exception) {
            if ('game_proposal_not_author' === $exception->getMessage()) {
                throw new ForbiddenException('Seul l\'auteur d\'une proposition peut la retirer.', 'game_proposal_not_author');
            }
            if ('game_proposal_removed' === $exception->getMessage()) {
                throw new ConflictException('L\'orga a déjà retiré ce jeu de la liste.', 'game_proposal_removed');
            }

            throw new ConflictException('Cette proposition est déjà retirée.', 'game_proposal_already_withdrawn');
        }

        $this->proposals->save($proposal);
        $this->logger->info('game_proposal.withdrawn', ['eventId' => $eventId, 'proposalId' => $proposalId]);
    }
}
