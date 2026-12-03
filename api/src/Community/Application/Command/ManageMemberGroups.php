<?php

declare(strict_types=1);

namespace App\Community\Application\Command;

use App\Community\Application\Port\MemberGroupUsageInterface;
use App\Community\Domain\Entity\MemberGroup;
use App\Community\Domain\Entity\MemberGroupMember;
use App\Community\Domain\Repository\MemberGroupRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\NotFoundException;
use App\Shared\Application\Exception\ValidationException;
use Psr\Clock\ClockInterface;

/**
 * Story 51.9: the admins write their groups of members. Each call is one unit of work. Adding a member already in
 * the group, or removing one who is not, changes nothing and is not an error.
 */
final readonly class ManageMemberGroups
{
    private const array MESSAGES = [
        'member_group_name_invalid' => 'Un nom de 1 à 60 caractères.',
        'member_group_description_invalid' => 'Une description de 500 caractères au plus.',
    ];

    public function __construct(
        private MemberGroupRepositoryInterface $groups,
        private MemberGroupUsageInterface $usage,
        private UserRepositoryInterface $users,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return string the id of the new group
     *
     * @throws ValidationException when the name or the description is invalid
     * @throws ConflictException   when another group has the name
     */
    public function create(string $name, ?string $description, string $adminId): string
    {
        $now = $this->clock->now();
        $group = $this->attempt(static fn () => MemberGroup::create(bin2hex(random_bytes(16)), $name, $description, $adminId, $now));
        $this->assertNameFree($group->getName(), null);
        $this->groups->save($group);

        return $group->getId();
    }

    /**
     * @throws NotFoundException   when the group does not exist
     * @throws ValidationException when the name or the description is invalid
     * @throws ConflictException   when another group has the name
     */
    public function revise(string $groupId, ?string $name, ?string $description): void
    {
        $group = $this->group($groupId);
        $now = $this->clock->now();
        $this->attempt(static fn () => $group->revise($name, $description, $now));
        $this->assertNameFree($group->getName(), $groupId);
        $this->groups->save($group);
    }

    /**
     * @throws NotFoundException when the group does not exist
     * @throws ConflictException when a published survey speaks to the group
     */
    public function delete(string $groupId): void
    {
        $group = $this->group($groupId);
        if ($this->usage->isAudienceOfPublishedSurvey($groupId)) {
            throw new ConflictException('Un sondage publié s\'adresse à ce groupe : il ne se supprime plus.', 'member_group_in_use');
        }
        $this->groups->remove($group);
    }

    /** @throws NotFoundException when the group or the account does not exist */
    public function addMember(string $groupId, string $userId): void
    {
        $this->group($groupId);
        $user = $this->users->findById($userId);
        if (null === $user || $user->isDeleted()) {
            throw new NotFoundException('Membre introuvable.', 'user_not_found');
        }
        if (null !== $this->groups->findMember($groupId, $userId)) {
            return;
        }
        $this->groups->saveMember(new MemberGroupMember($groupId, $userId, $this->clock->now()));
    }

    /** @throws NotFoundException when the group does not exist */
    public function removeMember(string $groupId, string $userId): void
    {
        $this->group($groupId);
        $member = $this->groups->findMember($groupId, $userId);
        if (null !== $member) {
            $this->groups->removeMember($member);
        }
    }

    private function group(string $groupId): MemberGroup
    {
        return $this->groups->find($groupId) ?? throw new NotFoundException('Groupe introuvable.', 'member_group_not_found');
    }

    private function assertNameFree(string $name, ?string $exceptId): void
    {
        if ($this->groups->nameTaken($name, $exceptId)) {
            throw new ConflictException('Un autre groupe porte déjà ce nom.', 'member_group_name_taken');
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $change
     *
     * @return T
     */
    private function attempt(callable $change): mixed
    {
        try {
            return $change();
        } catch (\DomainException $e) {
            $code = $e->getMessage();

            throw new ValidationException(self::MESSAGES[$code] ?? 'Groupe invalide.', [], $code);
        }
    }
}
