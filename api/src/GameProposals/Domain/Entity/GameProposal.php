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
    /** Story 57.6: the admin's short reason for taking a proposal out. */
    public const int REMOVAL_REASON_MAX_LENGTH = 200;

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
        /** Story 57.5: the place of the game in the evening's programme, null when the admin did not retain it. */
        #[ORM\Column(name: 'selected_rank', type: 'integer', nullable: true)]
        private ?int $selectedRank = null,
        /** Story 57.5: the game's Steam page, read from IGDB when it is retained. */
        #[ORM\Column(name: 'steam_app_id', type: 'integer', nullable: true)]
        private ?int $steamAppId = null,
        /** Story 57.6: the admin took the proposal out (off topic); its votes no longer count. */
        #[ORM\Column(name: 'removed_by_admin_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $removedByAdminAt = null,
        #[ORM\Column(name: 'removal_reason', type: 'string', length: 200, nullable: true)]
        private ?string $removalReason = null,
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
        // Story 57.6: the admin's removal stands (withdrawing would lift the block on proposing the game again).
        if (null !== $this->removedByAdminAt) {
            throw new \DomainException('game_proposal_removed');
        }
        $this->withdrawnAt = $now;
    }

    /**
     * Story 57.5: puts the game in the programme at `rank` (1 first), or takes it out with null. A withdrawn proposal
     * cannot be retained.
     *
     * @throws \DomainException game_proposal_withdrawn
     */
    public function retain(?int $rank, ?int $steamAppId): void
    {
        if (null !== $rank && !$this->isActive()) {
            throw new \DomainException('game_proposal_withdrawn');
        }
        $this->selectedRank = $rank;
        if (null !== $steamAppId) {
            $this->steamAppId = $steamAppId;
        }
    }

    public function getSelectedRank(): ?int
    {
        return $this->selectedRank;
    }

    public function getSteamAppId(): ?int
    {
        return $this->steamAppId;
    }

    public function getName(): string
    {
        return $this->name;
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

    /** Not withdrawn by its author nor taken out by an admin: it is in the list and takes votes. */
    public function isActive(): bool
    {
        return null === $this->withdrawnAt && null === $this->removedByAdminAt;
    }

    /**
     * Story 57.6: the admin takes an off-topic proposal out with a short reason its author sees. The row stays (and
     * keeps the game from being proposed again); it leaves the programme.
     *
     * @throws \DomainException game_proposal_removal_reason_invalid, game_proposal_not_active, game_proposal_retained
     */
    public function removeByAdmin(string $reason, \DateTimeImmutable $now): void
    {
        $reason = trim($reason);
        if ('' === $reason || mb_strlen($reason) > self::REMOVAL_REASON_MAX_LENGTH) {
            throw new \DomainException('game_proposal_removal_reason_invalid');
        }
        if (!$this->isActive()) {
            throw new \DomainException('game_proposal_not_active');
        }
        // The registrants were told of the programme: it changes through the game picks, which tell them again.
        if (null !== $this->selectedRank) {
            throw new \DomainException('game_proposal_retained');
        }
        $this->removedByAdminAt = $now;
        $this->removalReason = $reason;
    }

    public function isRemovedByAdmin(): bool
    {
        return null !== $this->removedByAdminAt;
    }

    public function getRemovalReason(): ?string
    {
        return $this->removalReason;
    }
}
