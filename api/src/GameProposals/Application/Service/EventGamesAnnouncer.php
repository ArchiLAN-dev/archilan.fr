<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Service;

use App\Communications\Application\Message\EventGamesSelectedMessage;
use App\Events\Domain\Entity\Event;
use App\GameProposals\Application\Message\NotifyEventGamesRecipientJob;
use App\GameProposals\Application\Query\EventRegistrantsQueryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Story 57.5: tells the registrants the games retained for the evening. Called after the selection was committed;
 * every send is best effort. The first announcement goes to the bell and by e-mail, a later change to the bell only.
 */
final readonly class EventGamesAnnouncer
{
    public const string SELECTED = 'event_games_selected';
    public const string UPDATED = 'event_games_updated';

    public function __construct(
        private EventRegistrantsQueryInterface $registrants,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
        private string $siteUrl,
    ) {
    }

    /**
     * @param list<string> $games the retained games, in order
     */
    public function announce(Event $event, array $games, bool $first): void
    {
        $eventUrl = sprintf('%s/evenements/%s#jeux-proposes', rtrim($this->siteUrl, '/'), $event->getId());
        $startsAt = $event->getStartsAt()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y \à H\hi');
        $payload = ['eventId' => $event->getId(), 'eventTitle' => $event->getTitle(), 'games' => $games];
        $recipients = $this->registrants->registrants($event->getId());

        foreach ($recipients as $recipient) {
            $mail = !$first || '' === $recipient['email'] ? null : new EventGamesSelectedMessage(
                $recipient['email'],
                '' === $recipient['displayName'] ? null : $recipient['displayName'],
                $event->getTitle(),
                $startsAt,
                $games,
                $eventUrl,
            );
            try {
                $this->messageBus->dispatch(new NotifyEventGamesRecipientJob($recipient['userId'], $first ? self::SELECTED : self::UPDATED, $payload, $mail));
            } catch (\Throwable $e) {
                $this->logger->warning('event_games.notice_failed', ['eventId' => $event->getId(), 'userId' => $recipient['userId'], 'error' => $e->getMessage()]);
            }
        }

        $this->logger->info('event_games.announced', ['eventId' => $event->getId(), 'first' => $first, 'count' => count($recipients)]);
    }
}
