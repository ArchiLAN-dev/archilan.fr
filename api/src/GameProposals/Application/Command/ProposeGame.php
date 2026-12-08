<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Domain\Entity\GameProposal;
use App\GameProposals\Domain\Entity\GameProposalReaction;
use App\GameProposals\Domain\Repository\GameProposalReactionRepositoryInterface;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Shared\Application\Exception\BadGatewayException;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.3: a registrant proposes a game for the evening, any game IGDB knows. The client sends only the IGDB id;
 * the name, cover, platforms and player counts are read again from IGDB. Proposing is voting (story 57.4): the author
 * votes for their game, and a game already proposed is not proposed twice, the member's vote goes to it instead.
 */
final readonly class ProposeGame
{
    public function __construct(
        private EventRepositoryInterface $events,
        private RegistrationRepositoryInterface $registrations,
        private GameProposalRepositoryInterface $proposals,
        private GameProposalReactionRepositoryInterface $reactions,
        private IgdbHttpClientInterface $igdb,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException   when the event has no vote on its games
     * @throws ConflictException   when the vote is over, the member's proposals are at the limit, or a race lost
     * @throws ForbiddenException  when the member is not registered to the event
     * @throws ValidationException when IGDB does not know the game
     * @throws BadGatewayException when IGDB does not answer
     */
    public function propose(string $eventId, string $userId, int $igdbId): ProposeGameResult
    {
        $now = $this->clock->now();
        self::assertCanTakePart($this->events, $this->registrations, $eventId, $userId, $now);

        $existing = $this->proposals->findActive($eventId, $igdbId);
        if (null !== $existing && $existing->isRemovedByAdmin()) {
            throw new ConflictException(sprintf('L\'orga a retiré ce jeu de la liste : %s', $existing->getRemovalReason() ?? ''), 'game_proposal_removed');
        }
        // Proposing a game already in the list is a vote for it, even once the proposals are closed (story 57.6).
        if (null !== $existing) {
            $this->voteFor($existing->getId(), $userId, $now);

            return new ProposeGameResult($existing->getId(), false);
        }

        $event = $this->events->findById($eventId);
        if (null !== $event && !$event->areGameProposalsOpen($now)) {
            throw new ConflictException('Les propositions sont fermées : tu peux encore voter pour les jeux de la liste.', 'game_proposals_closed');
        }

        if ($this->proposals->countActiveBy($eventId, $userId) >= GameProposal::MAX_ACTIVE_PER_MEMBER) {
            throw new ConflictException(sprintf('Tu as déjà proposé %d jeux : retires-en un pour en proposer un autre.', GameProposal::MAX_ACTIVE_PER_MEMBER), 'game_proposal_limit');
        }

        try {
            $card = $this->igdb->fetchGameCard($igdbId);
        } catch (\Throwable $exception) {
            $this->logger->warning('game_proposal.igdb_failed', ['igdbId' => $igdbId, 'error' => $exception->getMessage()]);

            throw new BadGatewayException('La recherche de jeux ne répond pas pour le moment.', 'igdb_unavailable');
        }
        if (null === $card) {
            throw new ValidationException('Ce jeu est introuvable sur IGDB.', [], 'igdb_game_not_found');
        }

        $proposal = GameProposal::propose(
            self::newId($now),
            $eventId,
            $card->igdbId,
            $card->name,
            $card->slug,
            $card->coverUrl,
            $card->platforms,
            $card->maxPlayersOnline,
            $card->maxPlayersOffline,
            $userId,
            $now,
        );

        try {
            $this->proposals->save($proposal);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictException('Ce jeu vient d\'être proposé par quelqu\'un d\'autre : recharge la liste.', 'game_proposal_taken');
        }

        $this->voteFor($proposal->getId(), $userId, $now);
        $this->logger->info('game_proposal.proposed', ['eventId' => $eventId, 'proposalId' => $proposal->getId(), 'igdbId' => $igdbId]);

        return new ProposeGameResult($proposal->getId(), true);
    }

    /**
     * Story 57.3: who may propose (and, from story 57.4, vote): a member with a registration that is not cancelled,
     * while the event's vote is open.
     *
     * @throws NotFoundException  when the event has no vote on its games
     * @throws ConflictException  when the vote is over
     * @throws ForbiddenException when the member is not registered
     */
    public static function assertCanTakePart(
        EventRepositoryInterface $events,
        RegistrationRepositoryInterface $registrations,
        string $eventId,
        string $userId,
        \DateTimeImmutable $now,
    ): void {
        $event = $events->findById($eventId);
        if (null === $event || !$event->isGameVoteEnabled()) {
            throw new NotFoundException('Pas de vote sur les jeux pour cet événement.', 'game_vote_not_found');
        }
        if (!$event->isGameVoteOpen($now)) {
            throw new ConflictException('Le vote sur les jeux est terminé.', 'game_vote_closed');
        }
        $registration = $registrations->findByEventAndUser($eventId, $userId);
        if (null === $registration || !$registration->isReserved()) {
            throw new ForbiddenException('Inscris-toi à l\'événement pour proposer un jeu.', 'game_vote_not_registered');
        }
    }

    private function voteFor(string $proposalId, string $userId, \DateTimeImmutable $now): void
    {
        $reaction = $this->reactions->find($proposalId, $userId) ?? GameProposalReaction::none($proposalId, $userId, $now);
        $reaction->vote(true, $now);
        $this->reactions->save($reaction);
    }

    private static function newId(\DateTimeImmutable $now): string
    {
        return sprintf('%014x', (int) $now->format('Uu')).bin2hex(random_bytes(9));
    }
}
