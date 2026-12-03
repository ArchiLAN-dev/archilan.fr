<?php

declare(strict_types=1);

namespace App\Community\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Story 51.9: a named group of members that the admins keep by hand ("Staff ArchiLAN 4", "Bêta-testeurs"), the
 * audience of a survey first, of other sendings later. Not to be confused with {@see FriendGroup}, a member's own
 * circle of friends. No hierarchy, no role inside the group; its members are {@see MemberGroupMember} rows.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_group')]
final class MemberGroup
{
    public const int MAX_NAME = 60;
    public const int MAX_DESCRIPTION = 500;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'string', length: 32)]
        private string $id,
        #[ORM\Column(type: 'string', length: 60)]
        private string $name,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $description,
        #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'created_by', type: 'string', length: 32)]
        private string $createdBy,
        #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $updatedAt,
    ) {
    }

    /** @throws \DomainException member_group_name_invalid, member_group_description_invalid */
    public static function create(string $id, string $name, ?string $description, string $createdBy, \DateTimeImmutable $now): self
    {
        return new self($id, self::validName($name), self::validDescription($description), $now, $createdBy, $now);
    }

    /**
     * Each null field is left as it is; an empty description removes it. Whether the name is taken by another group
     * is the application's to check.
     *
     * @throws \DomainException member_group_name_invalid, member_group_description_invalid
     */
    public function revise(?string $name, ?string $description, \DateTimeImmutable $now): void
    {
        $this->name = null === $name ? $this->name : self::validName($name);
        $this->description = null === $description ? $this->description : self::validDescription($description);
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @throws \DomainException member_group_name_invalid */
    private static function validName(string $name): string
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::MAX_NAME) {
            throw new \DomainException('member_group_name_invalid');
        }

        return $name;
    }

    /** @throws \DomainException member_group_description_invalid */
    private static function validDescription(?string $description): ?string
    {
        $description = null === $description ? '' : trim($description);
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw new \DomainException('member_group_description_invalid');
        }

        return '' === $description ? null : $description;
    }
}
