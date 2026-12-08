<?php

declare(strict_types=1);

namespace App\Events\Application\Command;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use App\Shared\Application\Support\PublicPagesRevalidation;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Story 57.3: the admin opens or closes the vote on the games of an event, and sets when it ends (by default the day
 * before the event starts). The event page shows the vote, so its public page is revalidated.
 */
final readonly class ConfigureGameVote
{
    public function __construct(
        private EventRepositoryInterface $eventRepository,
        private ClockInterface $clock,
        private PublicPagesRevalidation $publicPages,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws NotFoundException   when the event does not exist
     * @throws ValidationException when the vote would close after the event starts
     */
    public function configure(string $eventId, bool $enabled, ?\DateTimeImmutable $closesAt): void
    {
        $event = $this->eventRepository->findById($eventId);
        if (null === $event) {
            throw new NotFoundException('Événement introuvable.');
        }

        try {
            $event->configureGameVote($enabled, $closesAt, $this->clock->now());
        } catch (\DomainException) {
            throw new ValidationException('Le vote doit se terminer avant le début de l\'événement.', ['closesAt' => ['Le vote doit se terminer avant le début de l\'événement.']], 'game_vote_closes_after_start');
        }

        $this->eventRepository->save($event);
        $this->publicPages->eventChanged($eventId);
        $this->logger->info('event.game_vote_configured', ['eventId' => $eventId, 'enabled' => $enabled]);
    }
}
