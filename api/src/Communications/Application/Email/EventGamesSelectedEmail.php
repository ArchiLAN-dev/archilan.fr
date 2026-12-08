<?php

declare(strict_types=1);

namespace App\Communications\Application\Email;

/** Story 57.5: the games of an evening the member is registered to, retained by the organisers after the vote. */
final class EventGamesSelectedEmail extends ArchilanEmail
{
    /**
     * @param list<string> $games
     */
    public function __construct(
        private readonly string $recipientEmail,
        private readonly ?string $recipientDisplayName,
        private readonly string $eventTitle,
        private readonly string $startsAt,
        private readonly array $games,
        private readonly string $eventUrl,
        private readonly string $siteUrl = '',
    ) {
    }

    public function to(): string
    {
        return $this->recipientEmail;
    }

    public function toName(): ?string
    {
        return $this->recipientDisplayName;
    }

    public function subject(): string
    {
        return "Au programme - {$this->eventTitle}";
    }

    public function textBody(): string
    {
        $name = $this->recipientDisplayName ?? $this->recipientEmail;
        $games = implode("\n", array_map(static fn (string $game): string => "- {$game}", $this->games));

        return <<<TEXT
        Bonjour {$name},

        Le vote est clos : voici les jeux retenus pour "{$this->eventTitle}" ({$this->startsAt}).

        {$games}

        Pense à les installer, ou à les acheter, avant le jour J.

        Les détails : {$this->eventUrl}

        À bientôt !
        L'équipe ArchiLAN
        TEXT;
    }

    public function htmlBody(): string
    {
        $inner = self::heading('Au programme')
            .self::greeting($this->recipientDisplayName ?? $this->recipientEmail)
            .self::paragraph('Le vote est clos : voici les jeux retenus pour '.self::strong($this->eventTitle).' ('.self::escape($this->startsAt).').')
            .self::bulletList('Jeux retenus', $this->games)
            .self::paragraph('Pense à les installer, ou à les acheter, avant le jour J.')
            .self::button($this->eventUrl, 'Voir les jeux')
            .self::signature();

        return $this->htmlLayout($inner, "Les jeux de {$this->eventTitle} sont choisis.", self::logoUrlFor($this->siteUrl));
    }
}
