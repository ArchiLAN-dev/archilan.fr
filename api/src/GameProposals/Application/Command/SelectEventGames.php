<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameProposals\Application\Service\EventGamesAnnouncer;
use App\GameProposals\Domain\Entity\GameProposal;
use App\GameProposals\Domain\Repository\GameProposalRepositoryInterface;
use App\GameSelection\Application\Port\IgdbHttpClientInterface;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use App\Shared\Application\Support\PublicPagesRevalidation;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.5: the organisers retain the games of the evening, in the order they like, whatever the ranking (the vote
 * is indicative). Retaining closes the vote. Once committed, the registrants are told: by e-mail the first time, by
 * a notification for a later change. An empty list takes every game out of the programme and tells nobody.
 */
final readonly class SelectEventGames
{
    public function __construct(
        private EventRepositoryInterface $events,
        private GameProposalRepositoryInterface $proposals,
        private IgdbHttpClientInterface $igdb,
        private EventGamesAnnouncer $announcer,
        private ClockInterface $clock,
        private PublicPagesRevalidation $publicPages,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $proposalIds the retained proposals, first of the programme first
     *
     * @throws NotFoundException   when the event has no vote on its games
     * @throws ValidationException when an id is not an active proposal of the event, or comes twice
     */
    public function select(string $eventId, array $proposalIds): void
    {
        $event = $this->events->findById($eventId);
        if (null === $event || !$event->isGameVoteEnabled()) {
            throw new NotFoundException('Pas de vote sur les jeux pour cet événement.', 'game_vote_not_found');
        }
        if (count(array_unique($proposalIds)) !== count($proposalIds)) {
            throw new ValidationException('Un jeu est retenu deux fois.', ['proposalIds' => ['Un jeu est retenu deux fois.']], 'game_selection_duplicate');
        }

        $active = [];
        foreach ($this->proposals->findActiveByEvent($eventId) as $proposal) {
            $active[$proposal->getId()] = $proposal;
        }
        $ranks = array_flip($proposalIds);
        if ([] !== array_diff_key($ranks, $active)) {
            throw new ValidationException('Un des jeux retenus n\'est pas proposé pour cet événement.', ['proposalIds' => ['Un des jeux retenus n\'est pas proposé pour cet événement.']], 'game_proposal_not_found');
        }

        $now = $this->clock->now();
        foreach ($active as $id => $proposal) {
            $rank = isset($ranks[$id]) ? $ranks[$id] + 1 : null;
            $proposal->retain($rank, null === $rank ? null : $this->steamAppId($proposal));
        }
        $games = array_map(static fn (string $id): string => $active[$id]->getName(), $proposalIds);
        $first = false;
        if ([] !== $games) {
            $event->closeGameVote($now);
            $first = $event->announceGames($now);
        }

        // One flush writes the event and its proposals (the same unit of work) in one transaction.
        $this->events->save($event);
        $this->publicPages->eventChanged($eventId);
        $this->logger->info('event.games_selected', ['eventId' => $eventId, 'count' => count($games)]);

        // After the commit: the announcement never holds the transaction nor undoes it.
        if ([] !== $games) {
            $this->announcer->announce($event, $games, $first);
        }
    }

    /** The game's Steam page, read once from IGDB; none when IGDB does not know it or does not answer. */
    private function steamAppId(GameProposal $proposal): ?int
    {
        if (null !== $proposal->getSteamAppId()) {
            return null;
        }

        try {
            return $this->igdb->fetchSteamAppId($proposal->getIgdbId());
        } catch (\Throwable $exception) {
            $this->logger->warning('event.games_steam_lookup_failed', ['proposalId' => $proposal->getId(), 'error' => $exception->getMessage()]);

            return null;
        }
    }
}
