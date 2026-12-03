<?php

declare(strict_types=1);

namespace App\Membership\Application\Query;

final readonly class ActiveMembershipQuery implements ActiveMembershipQueryInterface
{
    public function __construct(private ActiveMembershipQueryInterface $query)
    {
    }

    public function hasActiveMembership(string $userId): bool
    {
        return $this->query->hasActiveMembership($userId);
    }

    public function activeMemberIds(array $userIds): array
    {
        return $this->query->activeMemberIds($userIds);
    }

    public function allActiveMemberIds(): array
    {
        return $this->query->allActiveMemberIds();
    }
}
