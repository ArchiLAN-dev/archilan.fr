<?php

declare(strict_types=1);

namespace App\GameProposals\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Story 57.3: a game a registrant proposes for an evening (any game, read from IGDB), for the others to vote on.
 * One active proposal per game and event: the partial unique index keeps a second one out even under a race.
 * Withdrawing keeps the row (the proposal leaves the list, its history stays).
 */
#[ORM\Entity]
#[ORM\Table(name: 'game_proposal')]
#[ORM\Index(name: 'idx_game_proposal_event', columns: ['event_id', 'withdrawn_at'])]
#[ORM\UniqueConstraint(name: 'uniq_game_proposal_active', columns: ['event_id', 'igdb_id'], options: ['where' => '(withdrawn_at IS NULL)'])]
final class GameProposal
{
    /** Story 57.3: one member cannot fill the list alone. */
    public const int MAX_ACTIVE_PER_MEMBER = 5;

    /**
     * @param list<string> $platforms
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'string', length: 32)]
        private string $id,
        #[ORM\Column(name: 'event_id', type: 'string', length: 32)]
        private string $eventId,
        #[ORM\Column(name: 'igdb_id', type: 'integer')]
        private int $igdbId,
        #[ORM\Column(type: 'string', length: 255)]
        private string $name,
        #[ORM\Column(type: 'string', length: 255)]
        private string $slug,
        #[ORM\Column(name: 'cover_url', type: 'string', length: 512, nullable: true)]
        private ?string $coverUrl,
        /** @var list<string> */
        #[ORM\Column(type: 'json')]
        private array $platforms,
        #[ORM\Column(name: 'max_players_online', type: 'integer', nullable: true)]
        private ?int $maxPlayersOnline,
        #[ORM\Column(name: 'max_players_offline', type: 'integer', nullable: true)]
        private ?int $maxPlayersOffline,
        #[ORM\Column(name: 'proposed_by', type: 'string', length: 32)]
        private string $proposedBy,
        #[ORM\Column(name: 'proposed_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $proposedAt,
        #[ORM\Column(name: 'withdrawn_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $withdrawnAt = null,
    ) {
    }

    /**
     * @param list<string> $platforms
     */
    public static function propose(
        string $id,
        string $eventId,
        int $igdbId,
        string $name,
        string $slug,
        ?string $coverUrl,
        array $platforms,
        ?int $maxPlayersOnline,
        ?int $maxPlayersOffline,
        string $proposedBy,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $eventId, $igdbId, mb_substr($name, 0, 255), mb_substr($slug, 0, 255), $coverUrl, $platforms, $maxPlayersOnline, $maxPlayersOffline, $proposedBy, $now);
    }

    /**
     * Only its author withdraws a proposal, once.
     *
     * @throws \DomainException game_proposal_not_author, game_proposal_already_withdrawn
     */
    public function withdraw(string $userId, \DateTimeImmutable $now): void
    {
        if ($userId !== $this->proposedBy) {
            throw new \DomainException('game_proposal_not_author');
        }
        if (null !== $this->withdrawnAt) {
            throw new \DomainException('game_proposal_already_withdrawn');
        }
        $this->withdrawnAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getIgdbId(): int
    {
        return $this->igdbId;
    }

    public function getProposedBy(): string
    {
        return $this->proposedBy;
    }

    public function isActive(): bool
    {
        return null === $this->withdrawnAt;
    }
}
