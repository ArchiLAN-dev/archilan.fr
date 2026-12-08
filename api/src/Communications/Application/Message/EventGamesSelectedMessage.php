<?php

declare(strict_types=1);

namespace App\Communications\Application\Message;

/** Story 57.5: the organisers retained the games of an evening the registrants voted on. */
final readonly class EventGamesSelectedMessage
{
    /**
     * @param list<string> $games the retained games, in the programme's order
     */
    public function __construct(
        public string $userEmail,
        public ?string $userDisplayName,
        public string $eventTitle,
        public string $startsAt,
        public array $games,
        public string $eventUrl,
    ) {
    }
}
