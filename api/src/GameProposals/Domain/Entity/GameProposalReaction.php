<?php

declare(strict_types=1);

namespace App\GameProposals\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Story 57.4: what one registrant says of one proposed game: they want to play it (a vote, as many as they like) and,
 * apart from that, they already own it. A row with neither flag is kept (the member changed their mind).
 */
#[ORM\Entity]
#[ORM\Table(name: 'game_proposal_reaction')]
final class GameProposalReaction
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'proposal_id', type: 'string', length: 32)]
        private string $proposalId,
        #[ORM\Id]
        #[ORM\Column(name: 'user_id', type: 'string', length: 32)]
        private string $userId,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $voted,
        #[ORM\Column(type: 'boolean', options: ['default' => false])]
        private bool $owns,
        #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function none(string $proposalId, string $userId, \DateTimeImmutable $now): self
    {
        return new self($proposalId, $userId, false, false, $now);
    }

    public function vote(bool $voted, \DateTimeImmutable $now): void
    {
        $this->voted = $voted;
        $this->updatedAt = $now;
    }

    public function own(bool $owns, \DateTimeImmutable $now): void
    {
        $this->owns = $owns;
        $this->updatedAt = $now;
    }

    public function hasVoted(): bool
    {
        return $this->voted;
    }

    public function owns(): bool
    {
        return $this->owns;
    }
}
