<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.3: the author withdraws their proposal while the vote is open. Story 57.4 adds the rule that nobody else
 * voted for it yet; until then nobody can.
 */
final readonly class WithdrawGameProposal
{
    public function __construct(
        private EventRepositoryInterface $events,
        private RegistrationRepositoryInterface $registrations,
        private GameProposalRepositoryInterface $proposals,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException  when the proposal does not exist (or is not of this event)
     * @throws ForbiddenException when the member is not its author, or not registered
     * @throws ConflictException  when the vote is over or the proposal already withdrawn
     */
    public function withdraw(string $eventId, string $proposalId, string $userId): void
    {
        $proposal = $this->proposals->find($proposalId);
        if (null === $proposal || $proposal->getEventId() !== $eventId) {
            throw new NotFoundException('Proposition introuvable.', 'game_proposal_not_found');
        }

        $now = $this->clock->now();
        ProposeGame::assertCanTakePart($this->events, $this->registrations, $eventId, $userId, $now);

        try {
            $proposal->withdraw($userId, $now);
        } catch (\DomainException $exception) {
            if ('game_proposal_not_author' === $exception->getMessage()) {
                throw new ForbiddenException('Seul l\'auteur d\'une proposition peut la retirer.', 'game_proposal_not_author');
            }

            throw new ConflictException('Cette proposition est déjà retirée.', 'game_proposal_already_withdrawn');
        }

        $this->proposals->save($proposal);
        $this->logger->info('game_proposal.withdrawn', ['eventId' => $eventId, 'proposalId' => $proposalId]);
    }
}
