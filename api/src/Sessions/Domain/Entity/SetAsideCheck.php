<?php

declare(strict_types=1);

namespace App\Sessions\Domain\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A check a player said they will not do (story 9.62): seen in game, it only holds filler.
 *
 * Archipelago has no such notion, so it lives on the site only and changes nothing of the tracking: the
 * reachability lists, `reachable_now` and the BK rule ignore it. Keyed like {@see SlotBlockEpisode}, by session and
 * Archipelago slot number, so it survives a pause and a relaunch from the save. A location id is only unique within
 * one game, which the slot pins down.
 */
#[ORM\Entity]
#[ORM\Table(name: 'session_set_aside_check')]
final class SetAsideCheck
{
    public const int MAX_LOCATION_NAME_LENGTH = 200;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'session_id', type: Types::STRING, length: 64)]
        private string $sessionId,

        /** The slot's Archipelago number, the key of the players push and of the slot pages. */
        #[ORM\Id]
        #[ORM\Column(name: 'slot_index', type: Types::INTEGER)]
        private int $slotIndex,

        /** An Archipelago location id, which may exceed 2^31. */
        #[ORM\Id]
        #[ORM\Column(name: 'location_id', type: Types::BIGINT)]
        private int|string $locationId,

        #[ORM\Column(name: 'location_name', type: Types::STRING, length: 200)]
        private string $locationName,

        #[ORM\Column(name: 'set_aside_by', type: Types::STRING, length: 36)]
        private string $setAsideBy,

        #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @throws \DomainException when the location id is negative or the name is empty or too long
     */
    public static function create(string $sessionId, int $slotIndex, int $locationId, string $locationName, string $userId, \DateTimeImmutable $now): self
    {
        $name = trim($locationName);
        if ($locationId < 0 || '' === $name || mb_strlen($name) > self::MAX_LOCATION_NAME_LENGTH) {
            throw new \DomainException('invalid_set_aside_check');
        }

        return new self($sessionId, $slotIndex, $locationId, $name, $userId, $now);
    }

    public function getSessionId(): string
    {
        return $this->sessionId;
    }

    public function getSlotIndex(): int
    {
        return $this->slotIndex;
    }

    public function getLocationId(): int
    {
        return (int) $this->locationId;
    }

    public function getLocationName(): string
    {
        return $this->locationName;
    }
}
