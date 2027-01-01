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

    /** Set aside by a player of the slot. */
    public const string ORIGIN_PLAYER = 'player';

    /** Excluded at generation, set aside by the site on the first reachability push (story 9.63). */
    public const string ORIGIN_EXCLUDED = 'excluded';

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

        /** Null on a check set aside by the site (story 9.63). */
        #[ORM\Column(name: 'set_aside_by', type: Types::STRING, length: 36, nullable: true)]
        private ?string $setAsideBy,

        #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $createdAt,

        #[ORM\Column(name: 'origin', type: Types::STRING, length: 16, options: ['default' => self::ORIGIN_PLAYER])]
        private string $origin = self::ORIGIN_PLAYER,
    ) {
    }

    /**
     * @throws \DomainException when the location id is negative or the name is empty or too long
     */
    public static function create(string $sessionId, int $slotIndex, int $locationId, string $locationName, string $userId, \DateTimeImmutable $now): self
    {
        return new self($sessionId, $slotIndex, $locationId, self::validName($locationId, $locationName), $userId, $now);
    }

    /**
     * A location the generation excluded: it only holds filler, like a check a player sets aside (story 9.63).
     *
     * @throws \DomainException when the location id is negative or the name is empty or too long
     */
    public static function createExcluded(string $sessionId, int $slotIndex, int $locationId, string $locationName, \DateTimeImmutable $now): self
    {
        return new self($sessionId, $slotIndex, $locationId, self::validName($locationId, $locationName), null, $now, self::ORIGIN_EXCLUDED);
    }

    /**
     * @throws \DomainException when the location id is negative or the name is empty or too long
     */
    private static function validName(int $locationId, string $locationName): string
    {
        $name = trim($locationName);
        if ($locationId < 0 || '' === $name || mb_strlen($name) > self::MAX_LOCATION_NAME_LENGTH) {
            throw new \DomainException('invalid_set_aside_check');
        }

        return $name;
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

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function getSetAsideBy(): ?string
    {
        return $this->setAsideBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
