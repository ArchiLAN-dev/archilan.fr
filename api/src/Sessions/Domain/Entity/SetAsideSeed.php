<?php

declare(strict_types=1);

namespace App\Sessions\Domain\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A slot whose excluded locations were set aside once (story 9.63).
 *
 * The seeding happens on the first reachability push that lists them, never again: a check the player takes back
 * stays taken back. Keyed like {@see SetAsideCheck}, by session and Archipelago slot number.
 */
#[ORM\Entity]
#[ORM\Table(name: 'session_set_aside_seed')]
final class SetAsideSeed
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'session_id', type: Types::STRING, length: 64)]
        private string $sessionId,

        #[ORM\Id]
        #[ORM\Column(name: 'slot_index', type: Types::INTEGER)]
        private int $slotIndex,

        #[ORM\Column(name: 'seeded_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $seededAt,
    ) {
    }

    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    public function getSlotIndex(): int
    {
        return $this->slotIndex;
    }

    public function getSeededAt(): \DateTimeImmutable
    {
        return $this->seededAt;
    }
}
