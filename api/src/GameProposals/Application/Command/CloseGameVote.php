<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Support\PublicPagesRevalidation;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/** Story 57.5: the admin closes the vote on the games before its date; proposals and votes stop at once. */
final readonly class CloseGameVote
{
    public function __construct(
        private EventRepositoryInterface $events,
        private ClockInterface $clock,
        private PublicPagesRevalidation $publicPages,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException when the event has no vote on its games
     */
    public function close(string $eventId): void
    {
        $event = $this->events->findById($eventId);
        if (null === $event || !$event->isGameVoteEnabled()) {
            throw new NotFoundException('Pas de vote sur les jeux pour cet événement.', 'game_vote_not_found');
        }

        $event->closeGameVote($this->clock->now());
        $this->events->save($event);
        $this->publicPages->eventChanged($eventId);
        $this->logger->info('event.game_vote_closed', ['eventId' => $eventId]);
    }
}
